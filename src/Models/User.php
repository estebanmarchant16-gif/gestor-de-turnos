<?php

declare(strict_types=1);

namespace App\Models;

use JsonSerializable;

final readonly class User implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public string $passwordHash,
        public Role $role,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            $row['name'],
            $row['email'],
            $row['password_hash'],
            Role::from($row['role']),
        );
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /**
     * El hash de la contraseña nunca sale por la API.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'email' => $this->email, 'role' => $this->role];
    }
}
