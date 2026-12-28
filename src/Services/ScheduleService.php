<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Models\BlockedPeriod;
use App\Models\BusinessDay;
use App\Models\TimeRange;
use App\Repositories\AppointmentRepository;
use App\Repositories\ProfessionalRepository;
use App\Repositories\ScheduleRepository;

final readonly class ScheduleService
{
    public function __construct(
        private Database $db,
        private ScheduleRepository $schedule,
        private ProfessionalRepository $professionals,
        private AppointmentRepository $appointments,
        private Clock $clock,
    ) {
    }

    /** @return list<BusinessDay> */
    public function week(): array
    {
        return $this->schedule->week();
    }

    /**
     * Cambia el horario semanal. Los turnos ya reservados se mantienen.
     *
     * @param list<BusinessDay> $days
     */
    public function saveWeek(array $days): void
    {
        $this->db->transaction(function () use ($days): void {
            foreach ($days as $day) {
                $this->schedule->saveDay($day);
            }
        });
    }

    /** @return list<BlockedPeriod> */
    public function upcomingBlocks(): array
    {
        return $this->schedule->blocksEndingAfter($this->clock->now());
    }

    /** Un bloqueo no puede pisar turnos activos: primero hay que resolverlos con el cliente. */
    public function block(?int $professionalId, TimeRange $range, string $reason): int
    {
        return $this->db->transaction(function () use ($professionalId, $range, $reason): int {
            // El mismo bloqueo que usa la reserva, para que no entre un turno mientras se comprueba.
            if ($professionalId === null) {
                $this->professionals->lockAll();
            } elseif ($this->professionals->lock($professionalId) === null) {
                throw new ValidationException(['professional_id' => 'Este profesional no existe.']);
            }

            $affected = count($this->appointments->activeOverlapping($professionalId, $range));
            if ($affected > 0) {
                throw HttpException::conflict(
                    'hay_turnos_en_el_periodo',
                    "Hay {$affected} turno(s) activo(s) en ese período. Cancélalos antes de bloquearlo.",
                );
            }

            return $this->schedule->createBlock($professionalId, $range, $reason);
        });
    }

    public function unblock(int $id): void
    {
        if (!$this->schedule->deleteBlock($id)) {
            throw HttpException::notFound('El bloqueo no existe.');
        }
    }
}
