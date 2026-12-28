<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use JsonSerializable;

/** Horario de atención de un día de la semana (0 = domingo). */
final readonly class BusinessDay implements JsonSerializable
{
    public function __construct(
        public int $dayOfWeek,
        public string $startTime,
        public string $endTime,
        public bool $isOpen,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['day_of_week'],
            substr($row['start_time'], 0, 5),
            substr($row['end_time'], 0, 5),
            (bool) $row['is_open'],
        );
    }

    /** El horario aplicado a una fecha concreta, o null si ese día no se atiende. */
    public function on(DateTimeImmutable $date): ?TimeRange
    {
        return $this->isOpen
            ? new TimeRange($date->modify($this->startTime), $date->modify($this->endTime))
            : null;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'day_of_week' => $this->dayOfWeek,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'is_open' => $this->isOpen,
        ];
    }
}
