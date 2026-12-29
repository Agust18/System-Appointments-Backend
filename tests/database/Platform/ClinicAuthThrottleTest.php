<?php

use App\Exception\Validation\ValidationException;
use CodeIgniter\Throttle\Throttler;
use CodeIgniter\Test\Mock\MockCache;
use Config\Services;

require_once __DIR__ . '/PlatformEndpointTestCase.php';

/**
 * Límite de intentos de login, forgot-password y reset-password sobre el router y los filtros reales.
 *
 * Los bodies son inválidos a propósito: los filtros corren antes que el controller, así que un
 * request dentro del límite termina en ValidationException (sin buscar usuarios ni mandar emails)
 * y el que lo excede devuelve un 429. En tests el cache es 'dummy', por eso se inyecta un MockCache
 * propio, el mismo entre requests, y un reloj fijo para que el cupo no se recargue durante el test.
 *
 * @internal
 */
final class ClinicAuthThrottleTest extends PlatformEndpointTestCase
{
    private MockCache $cache;
    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = new MockCache();
        $this->now   = time();
        $this->db->table('tenants')->insert(['slug' => 'clinica-sur', 'name' => 'Clínica Sur', 'status' => 'active']);
    }

    /** true = pasó los filtros; false = 429 */
    private function passes(string $route, array $body, string $slug = 'demo'): bool
    {
        $this->resetServices();
        Services::injectMock('cache', $this->cache);
        Services::injectMock('throttler', (new Throttler($this->cache))->setTestTime($this->now));

        try {
            $response = $this->withHeaders(['X-Tenant' => $slug])->withBodyFormat('json')->post($route, $body);
        } catch (ValidationException) {
            return true;
        }

        $response->assertStatus(429);
        $this->assertNotSame('', $response->response()->getHeaderLine('Retry-After'));

        return false;
    }

    private function assertAllowedExactly(int $times, string $route, array $body): void
    {
        for ($i = 1; $i <= $times; $i++) {
            $this->assertTrue($this->passes($route, $body), "El intento {$i} debía pasar");
        }

        $this->assertFalse($this->passes($route, $body), 'El siguiente debía frenarse');
    }

    public function testLoginAllowsFiveAttemptsPerAccount(): void
    {
        $this->assertAllowedExactly(5, 'login', ['email' => 'ana@sur.test']);

        // Mayúsculas y espacios no abren un cupo nuevo.
        $this->assertFalse($this->passes('login', ['email' => '  ANA@Sur.test ']));
    }

    public function testABlockedAccountDoesNotBlockOtherAccountsNorOtherClinics(): void
    {
        $this->assertAllowedExactly(5, 'login', ['email' => 'ana@sur.test']);

        $this->assertTrue($this->passes('login', ['email' => 'beto@sur.test']));
        $this->assertTrue($this->passes('login', ['email' => 'ana@sur.test'], 'clinica-sur'));
    }

    public function testLoginAlsoLimitsByIpWhenTheEmailKeepsChanging(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->assertTrue($this->passes('login', ['email' => "persona{$i}@sur.test"]), "El intento {$i} debía pasar");
        }

        $this->assertFalse($this->passes('login', ['email' => 'otra@sur.test']));
    }

    public function testForgotPasswordAllowsThreeRequestsPerEmail(): void
    {
        $this->assertAllowedExactly(3, 'forgot-password', ['email' => 'no-es-un-email']);
    }

    public function testResetPasswordIsLimitedByIp(): void
    {
        $this->assertAllowedExactly(20, 'reset-password', []);
    }
}
