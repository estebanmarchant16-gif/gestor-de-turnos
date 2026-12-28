<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;
use App\Models\AppointmentStatus as Status;
use App\Models\BusinessDay;
use App\Models\Role;
use App\Models\TimeRange;
use App\Repositories\AppointmentRepository;
use App\Repositories\ProfessionalRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use DateTimeImmutable;
use DateTimeZone;

/** Una barbería de ejemplo, con turnos alrededor de la fecha actual. */
final readonly class DemoSeeder
{
    public const PASSWORD = 'demo1234';

    private const CLOSED_DAY = '0';

    public function __construct(private Database $db, private DateTimeZone $timezone)
    {
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->db->transaction(fn () => $this->seed($now));
    }

    private function seed(DateTimeImmutable $now): void
    {
        $users = new UserRepository($this->db);
        $hash = AuthService::hashPassword(self::PASSWORD);
        $admin = $users->create('Administración', 'admin@demo.test', $hash, Role::Admin);
        $clients = [
            $users->create('Camila Rojas', 'cliente@demo.test', $hash, Role::Client),
            $users->create('Matías Fuentes', 'matias@demo.test', $hash, Role::Client),
            $users->create('Valentina Soto', 'valentina@demo.test', $hash, Role::Client),
            $users->create('Diego Paredes', 'diego@demo.test', $hash, Role::Client),
        ];

        $services = new ServiceRepository($this->db);
        $catalog = [
            ['Corte clásico', 'Tijera o máquina, con lavado.', 30, '12.00', true],
            ['Corte y barba', 'Corte completo y perfilado de barba.', 60, '20.00', true],
            ['Afeitado con navaja', 'Toalla caliente, navaja y bálsamo.', 45, '15.00', true],
            ['Color', 'Coloración completa. Incluye prueba de alergia.', 90, '35.00', true],
            ['Corte infantil', 'Hasta 12 años.', 30, '9.00', false],
        ];
        $durations = [];
        foreach ($catalog as [$name, $description, $minutes, $price, $active]) {
            $durations[] = [$services->create($name, $description, $minutes, $price, $active), $minutes];
        }

        $professionals = new ProfessionalRepository($this->db);
        $staff = [
            $professionals->create('Andrés', true),
            $professionals->create('Julia', true),
            $professionals->create('Tomás', true),
        ];

        $schedule = new ScheduleRepository($this->db, $this->timezone);
        for ($day = 0; $day <= 6; $day++) {
            $schedule->saveDay(new BusinessDay($day, '09:00', $day === 6 ? '14:00' : '19:00', $day !== 0));
        }

        // [días hábiles desde hoy, hora, profesional, servicio, cliente, estados recorridos, motivo final, nota]
        $plan = [
            [-3, '10:00', 0, 0, 0, [Status::Confirmed, Status::Completed], null, ''],
            [-3, '11:00', 1, 1, 1, [Status::Confirmed, Status::NoShow], 'No llegó ni avisó', ''],
            [-2, '09:30', 2, 2, 2, [Status::Confirmed, Status::Completed], null, ''],
            [-1, '12:00', 0, 1, 3, [Status::Cancelled], 'Viaje de trabajo', ''],
            [-1, '10:00', 1, 3, 0, [Status::Confirmed, Status::Completed], null, 'Tono castaño oscuro'],
            [0, '10:00', 0, 1, 3, [Status::Confirmed], null, ''],
            [0, '12:00', 0, 0, 2, [Status::Confirmed], null, ''],
            [0, '15:30', 0, 2, 1, [], null, ''],
            [0, '09:30', 1, 2, 1, [Status::Confirmed], null, ''],
            [0, '11:00', 1, 3, 2, [Status::Confirmed], null, 'Retoque de raíz'],
            [0, '16:00', 1, 0, 3, [Status::Cancelled], 'Se resfrió', ''],
            [0, '11:30', 2, 0, 3, [Status::Confirmed], null, ''],
            [0, '13:00', 2, 1, 2, [], null, ''],
            [1, '09:00', 0, 0, 1, [Status::Confirmed], null, ''],
            [1, '10:00', 0, 1, 0, [Status::Confirmed], null, 'Dejar largo arriba'],
            [1, '12:30', 0, 2, 3, [], null, ''],
            [1, '09:30', 1, 3, 2, [Status::Confirmed], null, ''],
            [1, '11:30', 1, 0, 3, [Status::Cancelled], 'Pidió cambiar de día', ''],
            [1, '12:00', 1, 0, 1, [], null, ''],
            [1, '10:30', 2, 1, 2, [], null, 'Primera visita'],
            [1, '12:00', 2, 2, 1, [Status::Confirmed], null, ''],
            [2, '11:00', 0, 0, 2, [], null, ''],
            [2, '09:00', 1, 1, 3, [Status::Confirmed], null, ''],
            [3, '10:00', 2, 3, 0, [], null, ''],
            [4, '09:30', 0, 2, 1, [Status::Confirmed], null, ''],
        ];

        $appointments = new AppointmentRepository($this->db, $this->timezone);
        foreach ($plan as [$offset, $time, $person, $service, $client, $path, $reason, $notes]) {
            // Los turnos de hoy se omiten si hoy está cerrado.
            if ($offset === 0 && $now->format('w') === self::CLOSED_DAY) {
                continue;
            }
            [$serviceId, $minutes] = $durations[$service];
            $range = TimeRange::fromDuration(self::openDay($now, $offset)->modify($time), $minutes);
            $id = $appointments->create($clients[$client], $serviceId, $staff[$person], $range, $notes);
            $appointments->logStatusChange($id, $clients[$client], null, Status::Pending, null);

            $from = Status::Pending;
            foreach ($path as $status) {
                $author = $status === Status::Cancelled ? $clients[$client] : $admin;
                $appointments->logStatusChange(
                    $id,
                    $author,
                    $from,
                    $status,
                    $status === end($path) ? $reason : null,
                );
                $from = $status;
            }
            $appointments->updateStatus($id, $from);
        }

        $training = self::openDay($now, 2);
        $schedule->createBlock(
            $staff[2],
            new TimeRange($training->modify('09:00'), $training->modify('12:00')),
            'Capacitación',
        );
        $holiday = self::openDay($now, 9);
        $schedule->createBlock(null, new TimeRange($holiday, $holiday->modify('+1 day')), 'Feriado');
    }

    /** El enésimo día abierto antes o después de hoy, para que ningún turno caiga en domingo. */
    private static function openDay(DateTimeImmutable $now, int $offset): DateTimeImmutable
    {
        $day = $now->modify('midnight');
        $step = $offset < 0 ? '-1 day' : '+1 day';
        for ($left = abs($offset); $left > 0;) {
            $day = $day->modify($step);
            if ($day->format('w') !== self::CLOSED_DAY) {
                $left--;
            }
        }

        return $day;
    }
}
