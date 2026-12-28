<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use DateTimeImmutable;

final readonly class LoginAttemptRepository
{
    private const DATE = 'Y-m-d H:i:s';

    public function __construct(private Database $db)
    {
    }

    public function add(string $email, string $ip, DateTimeImmutable $at): int
    {
        return $this->db->insert(
            'INSERT INTO login_attempts (email, ip, attempted_at) VALUES (:email, :ip, :at)',
            ['email' => $email, 'ip' => $ip, 'at' => $at->format(self::DATE)],
        );
    }

    public function countByIp(string $ip): int
    {
        return $this->db->fetchInt('SELECT COUNT(*) FROM login_attempts WHERE ip = :ip', ['ip' => $ip]);
    }

    public function countByEmailAndIp(string $email, string $ip): int
    {
        return $this->db->fetchInt(
            'SELECT COUNT(*) FROM login_attempts WHERE ip = :ip AND email = :email',
            ['ip' => $ip, 'email' => $email],
        );
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM login_attempts WHERE id = :id', ['id' => $id]);
    }

    public function deleteByEmailAndIp(string $email, string $ip): void
    {
        $this->db->execute(
            'DELETE FROM login_attempts WHERE ip = :ip AND email = :email',
            ['ip' => $ip, 'email' => $email],
        );
    }

    public function deleteUntil(DateTimeImmutable $limit): void
    {
        $this->db->execute(
            'DELETE FROM login_attempts WHERE attempted_at <= :limit',
            ['limit' => $limit->format(self::DATE)],
        );
    }
}
