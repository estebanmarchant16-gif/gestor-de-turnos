<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Error esperado, con el código HTTP y el mensaje que verá quien usa la API. */
class HttpException extends RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $message): self
    {
        return new self(400, 'peticion_invalida', $message);
    }

    public static function unauthorized(string $message = 'Inicia sesión para continuar.'): self
    {
        return new self(401, 'no_autenticado', $message);
    }

    public static function forbidden(string $message = 'No tienes permiso para hacer esto.'): self
    {
        return new self(403, 'sin_permiso', $message);
    }

    public static function notFound(string $message): self
    {
        return new self(404, 'no_encontrado', $message);
    }

    /** @param list<string> $allowed */
    public static function methodNotAllowed(array $allowed): self
    {
        return new self(
            405,
            'metodo_no_permitido',
            'Esta ruta no admite ese método.',
            ['Allow' => implode(', ', $allowed)],
        );
    }

    public static function tooManyRequests(string $message, int $retryAfterSeconds): self
    {
        return new self(429, 'demasiados_intentos', $message, ['Retry-After' => (string) $retryAfterSeconds]);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self(409, $code, $message);
    }
}
