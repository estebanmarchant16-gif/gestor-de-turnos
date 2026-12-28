<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\Role;
use App\Models\User;

final readonly class UserRepository
{
    public function __construct(private Database $db)
    {
    }

    public function find(int $id): ?User
    {
        $row = $this->db->fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $id]);

        return $row === null ? null : User::fromRow($row);
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->db->fetchOne('SELECT * FROM users WHERE email = :email', ['email' => $email]);

        return $row === null ? null : User::fromRow($row);
    }

    public function create(string $name, string $email, string $passwordHash, Role $role): int
    {
        return $this->db->insert(
            'INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :hash, :role)',
            ['name' => $name, 'email' => $email, 'hash' => $passwordHash, 'role' => $role->value],
        );
    }
}
