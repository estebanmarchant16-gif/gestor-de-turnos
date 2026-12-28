<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Models\Service;
use App\Models\TimeRange;
use App\Repositories\AppointmentRepository;
use App\Repositories\ScheduleRepository;
use DateTimeImmutable;

final readonly class AvailabilityService
{
    public function __construct(
        private ScheduleRepository $schedule,
        private AppointmentRepository $appointments,
        private SlotCalculator $calculator,
        private Clock $clock,
        private int $bookingMaxDays,
    ) {
    }

    /** @return list<TimeRange> */
    public function freeSlots(Service $service, int $professionalId, DateTimeImmutable $date): array
    {
        $open = $this->openingHours($date);
        if ($open === null || $open->start > $this->lastBookableMoment()) {
            return [];
        }
        $busy = [
            ...$this->appointments->activeOverlapping($professionalId, $open),
            ...$this->schedule->blocksOverlapping($professionalId, $open),
        ];

        return $this->calculator->freeSlots($open, $service->durationMinutes, $busy, $this->clock->now());
    }

    /**
     * Comprueba que se pueda reservar el intervalo. Para que el resultado siga siendo cierto
     * al insertar, hay que llamarlo con la agenda del profesional bloqueada.
     */
    public function assertBookable(int $professionalId, TimeRange $range): void
    {
        if ($range->start <= $this->clock->now()) {
            throw new ValidationException(['starts_at' => 'Elige un horario futuro.']);
        }
        if ($range->start > $this->lastBookableMoment()) {
            throw new ValidationException([
                'starts_at' => "Solo se puede reservar con hasta {$this->bookingMaxDays} días de anticipación.",
            ]);
        }

        $open = $this->openingHours($range->start);
        if ($open === null || !$open->contains($range)) {
            throw new ValidationException(['starts_at' => 'Está fuera del horario de atención.']);
        }
        if (!$this->calculator->isOnGrid($open, $range->start)) {
            throw new ValidationException(['starts_at' => 'No coincide con ninguno de los horarios ofrecidos.']);
        }

        $busy = $this->appointments->activeOverlapping($professionalId, $range) !== []
            || $this->schedule->blocksOverlapping($professionalId, $range) !== [];
        if ($busy) {
            throw HttpException::conflict('horario_ocupado', 'Ese horario ya no está disponible. Elige otro.');
        }
    }

    private function openingHours(DateTimeImmutable $date): ?TimeRange
    {
        return $this->schedule->day((int) $date->format('w'))?->on($date->modify('midnight'));
    }

    private function lastBookableMoment(): DateTimeImmutable
    {
        return $this->clock->now()->modify("+{$this->bookingMaxDays} days")->modify('23:59:59');
    }
}
