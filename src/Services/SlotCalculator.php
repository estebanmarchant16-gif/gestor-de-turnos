<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TimeRange;
use DateTimeImmutable;

/** Cálculo puro de horarios libres: sin base de datos ni reloj, fácil de probar. */
final readonly class SlotCalculator
{
    public function __construct(private int $stepMinutes)
    {
    }

    /**
     * @param list<TimeRange> $busy turnos activos y bloqueos
     * @return list<TimeRange> intervalos libres, dentro del horario y posteriores a $now
     */
    public function freeSlots(TimeRange $open, int $durationMinutes, array $busy, DateTimeImmutable $now): array
    {
        $slots = [];
        $slot = TimeRange::fromDuration($open->start, $durationMinutes);

        while ($open->contains($slot)) {
            if ($slot->start > $now && !$this->overlapsAny($slot, $busy)) {
                $slots[] = $slot;
            }
            $slot = TimeRange::fromDuration($slot->start->modify("+{$this->stepMinutes} minutes"), $durationMinutes);
        }

        return $slots;
    }

    /** Los turnos empiezan en múltiplos del paso, contados desde la apertura. */
    public function isOnGrid(TimeRange $open, DateTimeImmutable $start): bool
    {
        $seconds = $start->getTimestamp() - $open->start->getTimestamp();

        return $seconds % ($this->stepMinutes * 60) === 0;
    }

    /** @param list<TimeRange> $busy */
    private function overlapsAny(TimeRange $slot, array $busy): bool
    {
        foreach ($busy as $range) {
            if ($slot->overlaps($range)) {
                return true;
            }
        }

        return false;
    }
}
