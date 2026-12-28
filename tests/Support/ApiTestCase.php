<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Application;
use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\Request;
use App\Models\BusinessDay;
use App\Models\Role;
use App\Repositories\ProfessionalRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Prueba la aplicación completa contra una base MySQL real, sin servidor web.
 * El reloj está fijo en el lunes 5 de enero de 2026 a las 08:00.
 */
abstract class ApiTestCase extends TestCase
{
    protected const TUESDAY = '2026-01-06';

    protected static Database $db;

    protected static Config $config;

    protected FrozenClock $clock;

    protected ArraySession $session;

    protected int $adminId;

    protected int $clientId;

    protected int $otherClientId;

    /** Dura 60 minutos. */
    protected int $serviceId;

    protected int $professionalId;

    protected int $otherProfessionalId;

    protected string $ip = '203.0.113.1';

    private Application $app;

    public static function setUpBeforeClass(): void
    {
        self::$config = self::configForTests();
        self::$db = Database::connect(self::$config);
        $migrator = new Migrator(self::$db, __DIR__ . '/../../database/migrations');
        $migrator->reset();
        $migrator->migrate();
    }

    public static function configForTests(bool $demo = false): Config
    {
        $env = Env::load(__DIR__ . '/../../.env');

        return new Config(
            debug: true,
            timezone: new DateTimeZone('UTC'),
            secureCookies: false,
            dbHost: $env->string('DB_HOST', '127.0.0.1'),
            dbPort: $env->int('DB_PORT', 3306),
            dbName: $env->string('DB_TEST_NAME', 'turnos_test'),
            dbUser: $env->string('DB_USER', 'turnos'),
            dbPassword: $env->string('DB_PASSWORD', 'turnos'),
            slotStepMinutes: 30,
            bookingMaxDays: 60,
            cancellationMinHours: 24,
            demo: $demo,
        );
    }

    protected function setUp(): void
    {
        $tables = [
            'appointment_status_logs', 'appointments', 'blocked_periods',
            'business_hours', 'professionals', 'services', 'users', 'login_attempts',
        ];
        foreach ($tables as $table) {
            self::$db->execute("DELETE FROM {$table}");
        }

        $users = new UserRepository(self::$db);
        $this->adminId = $users->create('Admin', 'admin@test.dev', 'x', Role::Admin);
        $this->clientId = $users->create('Ana Pérez', 'ana@test.dev', 'x', Role::Client);
        $this->otherClientId = $users->create('Bruno Díaz', 'bruno@test.dev', 'x', Role::Client);
        $this->serviceId = (new ServiceRepository(self::$db))->create('Corte', '', 60, '10.00', true);
        $professionals = new ProfessionalRepository(self::$db);
        $this->professionalId = $professionals->create('Julia', true);
        $this->otherProfessionalId = $professionals->create('Tomás', true);

        $schedule = new ScheduleRepository(self::$db, self::$config->timezone);
        for ($day = 0; $day <= 6; $day++) {
            $schedule->saveDay(new BusinessDay($day, '09:00', '13:00', $day !== 0));
        }

        $this->clock = new FrozenClock(new DateTimeImmutable('2026-01-05 08:00', self::$config->timezone));
        $this->session = new ArraySession();
        $this->app = $this->application(self::$config);
    }

    private function application(Config $config): Application
    {
        return new Application($config, self::$db, $this->session, $this->clock);
    }

    protected function enableDemoMode(): void
    {
        $this->app = $this->application(self::configForTests(demo: true));
    }

    protected function actingAs(int $userId): static
    {
        $this->session->login($userId);

        return $this;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string>|null $headers null envía el token CSRF correcto
     * @return array{status: int, json: array<string, mixed>}
     */
    protected function call(string $method, string $uri, array $body = [], ?array $headers = null): array
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $response = $this->app->handle(new Request(
            $method,
            (string) parse_url($uri, PHP_URL_PATH),
            array_filter($query, is_string(...), ARRAY_FILTER_USE_KEY),
            $body,
            $headers ?? ['x-csrf-token' => $this->session->csrfToken()],
            ip: $this->ip,
        ));

        return [
            'status' => $response->status,
            'json' => $response->body === '' ? [] : json_decode($response->body, true, flags: JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array{status: int, json: array<string, mixed>}
     */
    protected function book(string $time, array $overrides = []): array
    {
        return $this->call('POST', '/api/appointments', [
            'service_id' => $this->serviceId,
            'professional_id' => $this->professionalId,
            'starts_at' => self::TUESDAY . "T{$time}",
            ...$overrides,
        ]);
    }

    /** @return list<string> horas libres del martes, como "09:00" */
    protected function freeTimes(): array
    {
        $response = $this->call('GET', '/api/availability?' . http_build_query([
            'service_id' => $this->serviceId,
            'professional_id' => $this->professionalId,
            'date' => self::TUESDAY,
        ]));
        self::assertSame(200, $response['status']);

        $times = [];
        foreach ($response['json']['data'] as $slot) {
            $times[] = substr($slot['starts_at'], 11);
        }

        return $times;
    }
}
