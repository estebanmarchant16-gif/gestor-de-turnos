<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeZone;
use DateTimeImmutable;
use JsonSerializable;

final readonly class BlockedPeriod implements JsonSerializable
{
    public function __construct(
        public int $id,
        public ?int $professionalId,
        public ?string $professionalName,
        public TimeRange $range,
        public string $reason,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row, DateTimeZone $timezone): self
    {
        return new self(
            (int) $row['id'],
            $row['professional_id'] === null ? null : (int) $row['professional_id'],
            $row['professional_name'],
            new TimeRange(
                new DateTimeImmutable($row['starts_at'], $timezone),
                new DateTimeImmutable($row['ends_at'], $timezone),
            ),
            $row['reason'],
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'professional_id' => $this->professionalId,
            'professional_name' => $this->professionalName,
            'starts_at' => $this->range->start->format('Y-m-d\TH:i'),
            'ends_at' => $this->range->end->format('Y-m-d\TH:i'),
            'reason' => $this->reason,
        ];
    }
}
