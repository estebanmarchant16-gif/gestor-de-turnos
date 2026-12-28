<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\AdminController;
use App\Controllers\AppointmentController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Middleware\HandleErrors;
use App\Middleware\RequireAuth;
use App\Middleware\VerifyCsrf;
use App\Models\Role;
use App\Repositories\AppointmentRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\ProfessionalRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\UserRepository;
use App\Services\AppointmentService;
use App\Services\AuthService;
use App\Services\AvailabilityService;
use App\Services\LoginThrottle;
use App\Services\ScheduleService;
use App\Services\SlotCalculator;

/** Raíz de composición: aquí se crean y conectan todas las piezas, y se declaran las rutas. */
final readonly class Application
{
    private Router $router;

    public function __construct(
        private Config $config,
        Database $db,
        private Session $session,
        Clock $clock,
    ) {
        $users = new UserRepository($db);
        $services = new ServiceRepository($db);
        $professionals = new ProfessionalRepository($db);
        $schedule = new ScheduleRepository($db, $config->timezone);
        $appointments = new AppointmentRepository($db, $config->timezone);

        $auth = new AuthService($users, $session, new LoginThrottle(new LoginAttemptRepository($db), $clock));
        $availability = new AvailabilityService(
            $schedule,
            $appointments,
            new SlotCalculator($config->slotStepMinutes),
            $clock,
            $config->bookingMaxDays,
        );
        $booking = new AppointmentService(
            $db,
            $appointments,
            $professionals,
            $services,
            $availability,
            $clock,
            $config->cancellationMinHours,
        );
        $scheduling = new ScheduleService($db, $schedule, $professionals, $appointments, $clock);

        $this->router = self::routes(
            new AuthController($auth, $session, $clock, $config->demo),
            new CatalogController($services, $professionals, $availability, $config->timezone),
            new AppointmentController($booking, $appointments, $config->timezone),
            new AdminController($services, $professionals, $scheduling, $config->timezone),
            [new RequireAuth($auth)],
            [new RequireAuth($auth, Role::Client)],
            [new RequireAuth($auth, Role::Admin)],
        );
    }

    public function handle(Request $request): Response
    {
        return Router::pipeline(
            [new HandleErrors($this->config->debug), new VerifyCsrf($this->session)],
            $this->router->dispatch(...),
        )($request);
    }

    /**
     * @param list<RequireAuth> $signedIn
     * @param list<RequireAuth> $client
     * @param list<RequireAuth> $admin
     */
    private static function routes(
        AuthController $auth,
        CatalogController $catalog,
        AppointmentController $appointments,
        AdminController $settings,
        array $signedIn,
        array $client,
        array $admin,
    ): Router {
        $r = new Router();

        $r->add('GET', '/api/auth/me', $auth->me(...));
        $r->add('POST', '/api/auth/register', $auth->register(...));
        $r->add('POST', '/api/auth/login', $auth->login(...));
        $r->add('POST', '/api/auth/logout', $auth->logout(...));

        $r->add('GET', '/api/services', $catalog->services(...));
        $r->add('GET', '/api/professionals', $catalog->professionals(...));
        $r->add('GET', '/api/availability', $catalog->availability(...));

        $r->add('GET', '/api/appointments', $appointments->listOwn(...), $client);
        $r->add('POST', '/api/appointments', $appointments->create(...), $client);
        $r->add('GET', '/api/appointments/{id}', $appointments->show(...), $signedIn);
        $r->add('POST', '/api/appointments/{id}/cancel', $appointments->cancel(...), $client);

        $r->add('GET', '/api/admin/appointments', $appointments->listAll(...), $admin);
        $r->add('PATCH', '/api/admin/appointments/{id}/status', $appointments->changeStatus(...), $admin);
        $r->add('GET', '/api/admin/services', $settings->services(...), $admin);
        $r->add('POST', '/api/admin/services', $settings->createService(...), $admin);
        $r->add('PUT', '/api/admin/services/{id}', $settings->updateService(...), $admin);
        $r->add('GET', '/api/admin/professionals', $settings->professionals(...), $admin);
        $r->add('POST', '/api/admin/professionals', $settings->createProfessional(...), $admin);
        $r->add('PUT', '/api/admin/professionals/{id}', $settings->updateProfessional(...), $admin);
        $r->add('GET', '/api/admin/business-hours', $settings->businessHours(...), $admin);
        $r->add('PUT', '/api/admin/business-hours', $settings->saveBusinessHours(...), $admin);
        $r->add('GET', '/api/admin/blocks', $settings->blocks(...), $admin);
        $r->add('POST', '/api/admin/blocks', $settings->createBlock(...), $admin);
        $r->add('DELETE', '/api/admin/blocks/{id}', $settings->deleteBlock(...), $admin);

        return $r;
    }
}
