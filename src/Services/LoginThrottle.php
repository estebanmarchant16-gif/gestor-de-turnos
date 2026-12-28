<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Exceptions\HttpException;
use App\Repositories\LoginAttemptRepository;

/**
 * Frena a quien prueba contraseñas. Cuenta por correo y dirección IP, no solo por correo:
 * así nadie puede dejar fuera de su cuenta a otra persona fallando a propósito.
 */
final readonly class LoginThrottle
{
    private const WINDOW_MINUTES = 15;

    private const MAX_PER_ACCOUNT = 5;

    /** Más alto, porque varias personas pueden compartir la misma conexión. */
    private const MAX_PER_IP = 20;

    public function __construct(private LoginAttemptRepository $attempts, private Clock $clock)
    {
    }

    /** El intento se anota antes de contarlo, para que varios simultáneos no pasen todos a la vez. */
    public function registerAttempt(string $email, string $ip): void
    {
        $now = $this->clock->now();
        $this->attempts->deleteUntil($now->modify('-' . self::WINDOW_MINUTES . ' minutes'));
        $id = $this->attempts->add($email, $ip, $now);

        if (
            $this->attempts->countByEmailAndIp($email, $ip) > self::MAX_PER_ACCOUNT
            || $this->attempts->countByIp($ip) > self::MAX_PER_IP
        ) {
            // Un intento rechazado no cuenta: insistir no alarga la espera.
            $this->attempts->delete($id);
            throw HttpException::tooManyRequests(
                'Demasiados intentos. Espera ' . self::WINDOW_MINUTES . ' minutos y vuelve a probar.',
                self::WINDOW_MINUTES * 60,
            );
        }
    }

    public function clear(string $email, string $ip): void
    {
        $this->attempts->deleteByEmailAndIp($email, $ip);
    }
}
