<?php

use App\Constants\Role;

require_once __DIR__ . '/../Platform/PlatformEndpointTestCase.php';

/**
 * GET /my-clinic: el admin ve el perfil de su clínica, y solo el de la suya.
 *
 * @internal
 */
final class MyClinicTest extends PlatformEndpointTestCase
{
    private int $otherId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (Role::NAMES as $id => $name) {
            $this->db->table('roles')->insert(['id' => $id, 'name' => $name]);
        }

        $this->db->table('tenants')->insert(['slug' => 'clinica-sur', 'name' => 'Clínica Sur', 'status' => 'active']);
        $this->otherId = $this->db->insertID();
        $this->db->table('tenant_settings')->insert([
            'tenant_id'               => $this->otherId,
            'name'                    => 'Sur Visible',
            'reply_to_email'          => 'respuestas@sur.test',
            'frontend_url'            => 'https://sur.tusturnos.test',
            'reception_email'         => 'recepcion@sur.test',
            'reception_email_enabled' => 0,
            'contact_phone'           => '2352506499',
            'address'                 => 'Calle 1 123',
        ]);
    }

    private function seedUser(int $tenantId, int $roleId): string
    {
        $token = bin2hex(random_bytes(16));
        $this->db->table('users')->insert([
            'tenant_id'             => $tenantId,
            'first_name'            => 'Ana',
            'last_name'             => 'Pérez',
            'email'                 => uniqid() . '@test.com',
            'password'              => 'hash',
            'dni'                   => random_int(1000000, 9999999),
            'role_id'               => $roleId,
            'token'                 => $token,
            'token_expiration_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
        ]);

        return $token;
    }

    private function getMyClinic(?string $token, string $slug)
    {
        return $this->withToken($token)->fresh()->withHeaders(['X-Tenant' => $slug])->get('my-clinic');
    }

    public function testAdminReadsTheProfileOfTheirClinicWithoutPlatformFields(): void
    {
        $result = $this->getMyClinic($this->seedUser($this->otherId, Role::ADMIN), 'clinica-sur');

        $result->assertStatus(200);
        $profile = $this->decode($result);
        $this->assertNotNull($profile['updatedAt']);
        unset($profile['updatedAt']);
        // assertSame sobre el array completo: también garantiza que no aparezcan campos de plataforma.
        $this->assertSame([
            'slug'                  => 'clinica-sur',
            'name'                  => 'Sur Visible',
            'replyToEmail'          => 'respuestas@sur.test',
            'receptionEmail'        => 'recepcion@sur.test',
            'receptionEmailEnabled' => false,
            'contactPhone'          => '2352506499',
            'contactWhatsapp'       => null,
            'contactEmail'          => null,
            'address'               => 'Calle 1 123',
            'openingHours'          => null,
        ], $profile);
    }

    public function testEachAdminOnlyReadsTheirOwnClinic(): void
    {
        $demoToken = $this->seedUser(1, Role::ADMIN);

        $own = $this->getMyClinic($demoToken, 'demo');
        $own->assertStatus(200);
        $this->assertSame('Demo', $this->decode($own)['name']);
        $this->assertStringNotContainsString('sur.test', $own->getJSON());

        // El token de una clínica no sirve pidiendo otra.
        $this->getMyClinic($demoToken, 'clinica-sur')->assertStatus(401);
    }

    public function testNonAdminRolesAnswer403(): void
    {
        $this->getMyClinic($this->seedUser(1, Role::RECEPTION), 'demo')->assertStatus(403);
        $this->getMyClinic($this->seedUser(1, Role::MEDICAL), 'demo')->assertStatus(403);
    }

    public function testWithoutTokenAnswers401(): void
    {
        $this->getMyClinic(null, 'demo')->assertStatus(401);
    }
}
