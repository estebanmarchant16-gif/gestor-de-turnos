<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\HttpException;
use App\Models\User;
use JsonException;

final readonly class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers nombres en minúsculas
     * @param array<string, string> $params parámetros de la ruta
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public array $body = [],
        public array $headers = [],
        public array $params = [],
        public ?User $user = null,
        public string $ip = '',
    ) {
    }

    /**
     * @param string $clientIpHeader cabecera donde el proxy de la plataforma escribe la IP del visitante.
     *     Solo debe indicarse si ese proxy la sobrescribe siempre; si no, cualquiera podría falsificarla.
     */
    public static function fromGlobals(string $clientIpHeader = ''): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        return new self(
            method: $_SERVER['REQUEST_METHOD'] ?? 'GET',
            path: '/' . trim(is_string($path) ? $path : '/', '/'),
            query: $_GET,
            body: self::decodeBody((string) file_get_contents('php://input')),
            headers: $headers,
            ip: self::clientIp($headers[strtolower($clientIpHeader)] ?? ''),
        );
    }

    private static function clientIp(string $forwarded): string
    {
        $ip = filter_var($forwarded, FILTER_VALIDATE_IP);

        return $ip === false ? (string) ($_SERVER['REMOTE_ADDR'] ?? '') : $ip;
    }

    /** @return array<string, mixed> */
    private static function decodeBody(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw HttpException::badRequest('El cuerpo de la petición no es JSON válido.');
        }
        if (!is_array($data)) {
            throw HttpException::badRequest('El cuerpo de la petición debe ser un objeto JSON.');
        }

        return $data;
    }

    public function isApi(): bool
    {
        return $this->path === '/api' || str_starts_with($this->path, '/api/');
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    public function id(): int
    {
        return (int) ($this->params['id'] ?? 0);
    }

    /** El usuario autenticado. Solo se llama desde rutas que exigen sesión. */
    public function requireUser(): User
    {
        return $this->user ?? throw HttpException::unauthorized();
    }

    /** @param array<string, string> $params */
    public function withParams(array $params): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->body,
            $this->headers,
            $params,
            $this->user,
            $this->ip,
        );
    }

    public function withUser(User $user): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->body,
            $this->headers,
            $this->params,
            $user,
            $this->ip,
        );
    }
}
