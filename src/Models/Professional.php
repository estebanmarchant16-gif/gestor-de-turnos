<?php

declare(strict_types=1);

namespace App\Models;

use JsonSerializable;

final readonly class Professional implements JsonSerializable
{
    public function __construct(public int $id, public string $name, public bool $isActive)
    {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self((int) $row['id'], $row['name'], (bool) $row['is_active']);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'is_active' => $this->isActive];
    }
}
