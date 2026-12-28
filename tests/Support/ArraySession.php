<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Session;

/** Sesión en memoria, para probar la aplicación sin cookies. */
final class ArraySession implements Session
{
    private ?int $userId = null;

    private int $tokenNumber = 1;

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function login(int $userId): void
    {
        $this->userId = $userId;
        $this->tokenNumber++;
    }

    public function logout(): void
    {
        $this->userId = null;
        $this->tokenNumber++;
    }

    public function csrfToken(): string
    {
        return "token-{$this->tokenNumber}";
    }
}
