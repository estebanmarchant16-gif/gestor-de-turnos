<?php

declare(strict_types=1);

namespace App\Core;

final class NativeSession implements Session
{
    public function __construct(private readonly bool $secureCookies)
    {
    }

    public function userId(): ?int
    {
        $this->start();

        return $_SESSION['user_id'] ?? null;
    }

    public function login(int $userId): void
    {
        $this->start();
        // Un identificador nuevo evita la fijación de sesión.
        session_regenerate_id(true);
        $_SESSION = ['user_id' => $userId];
    }

    public function logout(): void
    {
        $this->start();
        session_regenerate_id(true);
        $_SESSION = [];
    }

    public function csrfToken(): string
    {
        $this->start();

        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('turnos_session');
        session_start([
            'use_strict_mode' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $this->secureCookies,
        ]);
    }
}
