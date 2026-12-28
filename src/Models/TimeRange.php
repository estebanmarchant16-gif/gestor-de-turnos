<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use InvalidArgumentException;

/** Intervalo semiabierto [inicio, fin): un turno que termina a las 10:00 no choca con otro que empieza a las 10:00. */
final readonly class TimeRange
{
    public function __construct(public DateTimeImmutable $start, public DateTimeImmutable $end)
    {
        if ($end <= $start) {
            throw new InvalidArgumentException('El fin del intervalo debe ser posterior al inicio.');
        }
    }

    public static function fromDuration(DateTimeImmutable $start, int $minutes): self
    {
        return new self($start, $start->modify("+{$minutes} minutes"));
    }

    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $this->end > $other->start;
    }

    public function contains(self $other): bool
    {
        return $this->start <= $other->start && $this->end >= $other->end;
    }
}
