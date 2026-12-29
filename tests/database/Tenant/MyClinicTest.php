<?php

use App\Constants\Role;
use App\Exception\Validation\ValidationException;

require_once __DIR__ . '/../Platform/PlatformEndpointTestCase.php';

/**
 * GET y PUT /my-clinic: el admin ve y edita el perfil de su clínica, y solo el de la suya.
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

    private function putMyClinic(?string $token, string $slug, array $body)
    {
        return $this->withToken($token)->fresh()->withHeaders(['X-Tenant' => $slug])
            ->withBodyFormat('json')->put('my-clinic', $body);
    }

    /** @return array<string, mixed> */
    private function settingsRow(int $tenantId): array
    {
        return $this->db->query('SELECT * FROM tenant_settings WHERE tenant_id = ?', [$tenantId])->getRowArray();
    }

    /** @return array<string, string> errores por campo de la ValidationException que lanza el request */
    private function errorsOf(callable $request): array
    {
        try {
            $request();
        } catch (ValidationException $e) {
            return $e->getErrors();
        }

        $this->fail('Se esperaba ValidationException.');
    }

    public function testAdminUpdatesTheirProfileAndOnlyTheirOwnRow(): void
    {
        $demoBefore = $this->settingsRow(1);

        $result = $this->putMyClinic($this->seedUser($this->otherId, Role::ADMIN), 'clinica-sur', [
            'name'                  => '  Sur Nuevo ',
            'receptionEmail'        => 'mesa@sur.test',
            'receptionEmailEnabled' => true,
            'contactWhatsapp'       => '+54 9 2352 50-6499',
            'openingHours'          => 'Lunes a viernes de 9 a 18',
        ]);

        $result->assertStatus(200);
        $profile = $this->decode($result);
        $this->assertSame('Sur Nuevo', $profile['name']);
        $this->assertSame('mesa@sur.test', $profile['receptionEmail']);
        $this->assertTrue($profile['receptionEmailEnabled']);
        $this->assertSame('5492352506499', $profile['contactWhatsapp']);
        $this->assertSame('Lunes a viernes de 9 a 18', $profile['openingHours']);
        // Lo que no se envía no cambia.
        $this->assertSame('Calle 1 123', $profile['address']);
        $this->assertSame('Sur Nuevo', $this->settingsRow($this->otherId)['name']);
        $this->assertSame($demoBefore, $this->settingsRow(1));
    }

    public function testNullClearsAField(): void
    {
        $token = $this->seedUser($this->otherId, Role::ADMIN);

        $this->putMyClinic($token, 'clinica-sur', ['address' => null, 'contactPhone' => ''])->assertStatus(200);

        $row = $this->settingsRow($this->otherId);
        $this->assertNull($row['address']);
        $this->assertNull($row['contact_phone']);
    }

    public function testPlatformFieldsAreIgnored(): void
    {
        $token = $this->seedUser($this->otherId, Role::ADMIN);
        $before = $this->settingsRow($this->otherId);

        $this->putMyClinic($token, 'clinica-sur', [
            'name'           => 'Sur Nuevo',
            'frontendUrl'    => 'https://otro.test',
            'landingEnabled' => false,
            'heroTitle'      => 'Portada',
            'heroSubtitle'   => 'Bajada',
            'slug'           => 'otro-slug',
            'status'         => 'suspended',
            'tenantId'       => 1,
        ])->assertStatus(200);

        $row = $this->settingsRow($this->otherId);
        foreach (['tenant_id', 'frontend_url', 'landing_enabled', 'hero_title', 'hero_subtitle'] as $column) {
            $this->assertSame($before[$column], $row[$column], $column);
        }
        $tenant = $this->db->query('SELECT slug, status FROM tenants WHERE id = ?', [$this->otherId])->getRowArray();
        $this->assertSame(['slug' => 'clinica-sur', 'status' => 'active'], $tenant);

        // Solo campos de plataforma equivale a no enviar nada.
        $errors = $this->errorsOf(fn () => $this->putMyClinic($token, 'clinica-sur', ['frontendUrl' => 'https://otro.test']));
        $this->assertSame(['body'], array_keys($errors));
    }

    public function testInvalidDataIsRejectedAndLeavesTheRowIntact(): void
    {
        $token = $this->seedUser($this->otherId, Role::ADMIN);
        $before = $this->settingsRow($this->otherId);

        foreach ([
            'name'           => '',
            'receptionEmail' => 'no-es-email',
            'contactPhone'   => '<script>alert(1)</script>',
        ] as $field => $value) {
            $errors = $this->errorsOf(fn () => $this->putMyClinic($token, 'clinica-sur', [$field => $value, 'address' => 'Otra']));
            $this->assertSame([$field], array_keys($errors));
        }

        $this->assertSame($before, $this->settingsRow($this->otherId));
    }

    public function testNameAndTheEnabledFlagCannotBeCleared(): void
    {
        $token = $this->seedUser($this->otherId, Role::ADMIN);
        $before = $this->settingsRow($this->otherId);

        foreach ([['name', null], ['name', '  '], ['receptionEmailEnabled', null], ['receptionEmailEnabled', 'yes']] as [$field, $value]) {
            $errors = $this->errorsOf(fn () => $this->putMyClinic($token, 'clinica-sur', [$field => $value, 'address' => 'Otra']));
            $this->assertArrayHasKey($field, $errors);
        }

        $this->assertSame($before, $this->settingsRow($this->otherId));
    }

    public function testInvalidEmailsAndContactDataAreRejected(): void
    {
        $token = $this->seedUser($this->otherId, Role::ADMIN);
        $before = $this->settingsRow($this->otherId);
        $cases = [['contactWhatsapp', '123'], ['openingHours', str_repeat('a', 501)], ['contactEmail', 'no-es-email']];
        foreach (['replyToEmail', 'receptionEmail'] as $field) {
            foreach (['no-es-un-email', "a@b.co\r\nBcc: x@y.co", str_repeat('a', 250) . '@b.co'] as $bad) {
                $cases[] = [$field, $bad];
            }
        }

        foreach ($cases as [$field, $bad]) {
            $errors = $this->errorsOf(fn () => $this->putMyClinic($token, 'clinica-sur', [$field => $bad]));
            $this->assertArrayHasKey($field, $errors, "{$field}: {$bad}");
        }

        $this->assertSame($before, $this->settingsRow($this->otherId));
    }

    public function testContactIsPublishedWithoutInternalEmails(): void
    {
        $this->putMyClinic($this->seedUser($this->otherId, Role::ADMIN), 'clinica-sur', [
            'contactWhatsapp' => '+54 9 11 5555-1234',
            'contactEmail'    => 'info@sur.test',
        ])->assertStatus(200);

        $public = $this->withToken(null)->fresh()->withHeaders(['X-Tenant' => 'clinica-sur'])->get('tenant/config');

        $contact = $this->decode($public)['contact'];
        $this->assertSame('info@sur.test', $contact['email']);
        $this->assertSame('5491155551234', $contact['whatsapp']);
        foreach (['recepcion@sur.test', 'respuestas@sur.test', 'sur.tusturnos.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $public->getJSON());
        }
    }

    public function testOnlyTheAdminOfTheClinicCanUpdateIt(): void
    {
        $before = $this->settingsRow($this->otherId);
        $body = ['name' => 'Intruso'];

        $this->putMyClinic($this->seedUser($this->otherId, Role::RECEPTION), 'clinica-sur', $body)->assertStatus(403);
        $this->putMyClinic($this->seedUser($this->otherId, Role::MEDICAL), 'clinica-sur', $body)->assertStatus(403);
        $this->putMyClinic($this->seedUser(1, Role::ADMIN), 'clinica-sur', $body)->assertStatus(401);
        $this->putMyClinic(null, 'clinica-sur', $body)->assertStatus(401);

        $this->assertSame($before, $this->settingsRow($this->otherId));
    }
}
