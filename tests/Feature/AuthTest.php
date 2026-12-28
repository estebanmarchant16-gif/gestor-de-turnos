<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

final class AuthTest extends ApiTestCase
{
    private const ACCOUNT = ['name' => 'Carla', 'email' => 'carla@test.dev', 'password' => 'secreta123'];

    public function testRegisterLogoutAndLogin(): void
    {
        $registered = $this->call('POST', '/api/auth/register', self::ACCOUNT);
        self::assertSame(201, $registered['status']);
        self::assertSame('client', $registered['json']['user']['role']);
        self::assertStringNotContainsString('hash', (string) json_encode($registered['json']));

        self::assertNull($this->call('POST', '/api/auth/logout')['json']['user']);

        $login = $this->call('POST', '/api/auth/login', ['email' => 'CARLA@test.dev', 'password' => 'secreta123']);
        self::assertSame(200, $login['status']);
        self::assertSame('Carla', $this->call('GET', '/api/auth/me')['json']['user']['name']);
    }

    public function testRegisterIgnoresRole(): void
    {
        $response = $this->call('POST', '/api/auth/register', [...self::ACCOUNT, 'role' => 'admin']);

        self::assertSame('client', $response['json']['user']['role']);
    }

    public function testRejectsDuplicateEmail(): void
    {
        $response = $this->call('POST', '/api/auth/register', [...self::ACCOUNT, 'email' => 'ANA@test.dev']);

        self::assertSame(409, $response['status']);
        self::assertSame('correo_en_uso', $response['json']['error']['code']);
    }

    public function testRejectsWrongPasswordAndUnknownEmailAlike(): void
    {
        $this->call('POST', '/api/auth/register', self::ACCOUNT);
        $wrong = $this->call('POST', '/api/auth/login', ['email' => 'carla@test.dev', 'password' => 'otra']);
        $unknown = $this->call('POST', '/api/auth/login', ['email' => 'nadie@test.dev', 'password' => 'otra']);

        self::assertSame(401, $wrong['status']);
        self::assertSame($wrong, $unknown);
    }

    public function testWritesRequireTheCsrfToken(): void
    {
        $this->actingAs($this->clientId);

        foreach ([[], ['x-csrf-token' => 'otro']] as $headers) {
            $response = $this->call('POST', '/api/auth/logout', headers: $headers);
            self::assertSame(403, $response['status']);
            self::assertSame('csrf_invalido', $response['json']['error']['code']);
        }
    }

    public function testRolesAreEnforced(): void
    {
        self::assertSame(401, $this->call('GET', '/api/appointments')['status']);
        self::assertSame(401, $this->call('GET', '/api/admin/appointments')['status']);

        $this->actingAs($this->clientId);
        self::assertSame(200, $this->call('GET', '/api/appointments')['status']);
        self::assertSame(403, $this->call('GET', '/api/admin/appointments')['status']);

        $this->actingAs($this->adminId);
        self::assertSame(200, $this->call('GET', '/api/admin/appointments')['status']);
        self::assertSame(403, $this->book('09:00')['status']);
    }

    public function testUnknownRouteAndMethod(): void
    {
        self::assertSame(404, $this->call('GET', '/api/nada')['status']);
        self::assertSame(405, $this->call('DELETE', '/api/services')['status']);
    }
}
