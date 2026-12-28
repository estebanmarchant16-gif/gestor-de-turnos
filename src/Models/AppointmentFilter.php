<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class AppointmentFilter
{
    public const MAX_PER_PAGE = 100;

    public function __construct(
        public ?int $userId = null,
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $to = null,
        public ?AppointmentStatus $status = null,
        public ?int $serviceId = null,
        public ?int $professionalId = null,
        public ?string $client = null,
        public bool $newestFirst = false,
        public int $page = 1,
        public int $perPage = 20,
    ) {
    }
}
