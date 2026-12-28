<?php

declare(strict_types=1);

namespace App\Models;

use JsonSerializable;

final readonly class Service implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $name,
        public string $description,
        public int $durationMinutes,
        public string $price,
        public bool $isActive,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            $row['name'],
            $row['description'],
            (int) $row['duration_minutes'],
            $row['price'],
            (bool) $row['is_active'],
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'duration_minutes' => $this->durationMinutes,
            'price' => $this->price,
            'is_active' => $this->isActive,
        ];
    }
}
