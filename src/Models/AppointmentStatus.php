<?php

declare(strict_types=1);

namespace App\Models;

/** Máquina de estados del turno. Este es el único lugar donde se definen las transiciones. */
enum AppointmentStatus: string
{
    case Pending = 'pendiente';
    case Confirmed = 'confirmada';
    case Completed = 'completada';
    case Cancelled = 'cancelada';
    case NoShow = 'no_asistio';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Completed, self::Cancelled, self::NoShow],
            self::Completed, self::Cancelled, self::NoShow => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /** Estados que solo tienen sentido cuando ya llegó la hora del turno. */
    public function requiresStarted(): bool
    {
        return $this === self::Completed || $this === self::NoShow;
    }
}
