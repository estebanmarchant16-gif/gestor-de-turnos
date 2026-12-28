<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use DateTimeZone;
use JsonSerializable;

final readonly class Appointment implements JsonSerializable
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $clientName,
        public string $clientEmail,
        public int $serviceId,
        public string $serviceName,
        public int $professionalId,
        public string $professionalName,
        public TimeRange $range,
        public AppointmentStatus $status,
        public string $notes,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row, DateTimeZone $timezone): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['user_id'],
            $row['client_name'],
            $row['client_email'],
            (int) $row['service_id'],
            $row['service_name'],
            (int) $row['professional_id'],
            $row['professional_name'],
            new TimeRange(
                new DateTimeImmutable($row['starts_at'], $timezone),
                new DateTimeImmutable($row['ends_at'], $timezone),
            ),
            AppointmentStatus::from($row['status']),
            $row['notes'],
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'client' => ['id' => $this->userId, 'name' => $this->clientName, 'email' => $this->clientEmail],
            'service' => ['id' => $this->serviceId, 'name' => $this->serviceName],
            'professional' => ['id' => $this->professionalId, 'name' => $this->professionalName],
            'starts_at' => $this->range->start->format('Y-m-d\TH:i'),
            'ends_at' => $this->range->end->format('Y-m-d\TH:i'),
            'status' => $this->status,
            'allowed_transitions' => $this->status->allowedTransitions(),
            'notes' => $this->notes,
        ];
    }
}
