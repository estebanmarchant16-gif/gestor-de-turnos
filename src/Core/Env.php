<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Lee la configuración del entorno. Las variables reales tienen prioridad sobre el archivo .env. */
final class Env
{
    /** @param array<string, string> $fileValues */
    private function __construct(private readonly array $fileValues)
    {
    }

    public static function load(string $path): self
    {
        $values = [];
        $lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

        foreach ($lines ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = trim(trim($value), '"\'');
        }

        return new self($values);
    }

    public function string(string $key, ?string $default = null): string
    {
        $value = getenv($key);
        if ($value === false) {
            $value = $this->fileValues[$key] ?? $default;
        }

        return $value ?? throw new RuntimeException("Falta la variable de entorno {$key}.");
    }

    public function int(string $key, int $default): int
    {
        $value = $this->string($key, (string) $default);
        if (!ctype_digit($value)) {
            throw new RuntimeException("La variable de entorno {$key} debe ser un entero.");
        }

        return (int) $value;
    }

    public function bool(string $key, bool $default): bool
    {
        return filter_var($this->string($key, $default ? 'true' : 'false'), FILTER_VALIDATE_BOOL);
    }
}
