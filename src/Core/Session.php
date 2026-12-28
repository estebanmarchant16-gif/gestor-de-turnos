<?php

declare(strict_types=1);

namespace App\Core;

interface Session
{
    public function userId(): ?int;

    /** Asocia la sesión a un usuario y renueva su identificador y su token CSRF. */
    public function login(int $userId): void;

    public function logout(): void;

    public function csrfToken(): string;
}
