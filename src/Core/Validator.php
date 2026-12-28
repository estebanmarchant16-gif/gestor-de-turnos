<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\ValidationException;
use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Valida y convierte los datos de entrada, acumulando un mensaje por campo.
 * Cada método devuelve un valor utilizable aunque falle; validate() lanza al final si hubo errores.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    public function has(string $field): bool
    {
        return isset($this->data[$field]) && $this->data[$field] !== '';
    }

    public function string(string $field, int $max, int $min = 1): string
    {
        $value = $this->data[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return $this->fail($field, 'Debe ser un texto.', '');
        }
        $value = trim($value);
        $length = mb_strlen($value);
        if ($length === 0 && $min > 0) {
            return $this->fail($field, 'Este campo es obligatorio.', '');
        }
        if ($length < $min) {
            return $this->fail($field, "Debe tener al menos {$min} caracteres.", '');
        }
        if ($length > $max) {
            return $this->fail($field, "Debe tener como máximo {$max} caracteres.", '');
        }

        return $value;
    }

    public function email(string $field): string
    {
        $value = mb_strtolower($this->string($field, 190));
        if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return $this->fail($field, 'Ingresa un correo válido.', '');
        }

        return $value;
    }

    /** No recorta espacios. El tope es de 72 bytes porque bcrypt ignora el resto. */
    public function newPassword(string $field): string
    {
        $value = $this->data[$field] ?? '';
        if (!is_string($value) || mb_strlen($value) < 8) {
            return $this->fail($field, 'Debe tener al menos 8 caracteres.', '');
        }
        if (strlen($value) > 72) {
            return $this->fail($field, 'Es demasiado larga (máximo 72 bytes).', '');
        }

        return $value;
    }

    public function int(string $field, int $min, int $max): int
    {
        $value = filter_var($this->data[$field] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || is_bool($this->data[$field] ?? null)) {
            return $this->fail($field, 'Debe ser un número entero.', $min);
        }
        if ($value < $min || $value > $max) {
            return $this->fail($field, "Debe estar entre {$min} y {$max}.", $min);
        }

        return $value;
    }

    public function id(string $field): int
    {
        return $this->int($field, 1, 999_999_999);
    }

    /** Importe con hasta dos decimales, como texto para no perder precisión. */
    public function price(string $field): string
    {
        $value = $this->data[$field] ?? '';
        $value = is_int($value) || is_float($value) ? (string) $value : $value;
        if (!is_string($value) || preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $value) !== 1) {
            return $this->fail($field, 'Debe ser un importe válido, por ejemplo 25.50.', '0');
        }

        return $value;
    }

    public function bool(string $field): bool
    {
        $value = $this->data[$field] ?? null;

        return is_bool($value) ? $value : $this->fail($field, 'Debe ser verdadero o falso.', false);
    }

    public function date(string $field, DateTimeZone $timezone): DateTimeImmutable
    {
        return $this->parseDate($field, '!Y-m-d', 'Debe ser una fecha con formato AAAA-MM-DD.', $timezone);
    }

    public function dateTime(string $field, DateTimeZone $timezone): DateTimeImmutable
    {
        return $this->parseDate(
            $field,
            '!Y-m-d\TH:i',
            'Debe ser una fecha y hora con formato AAAA-MM-DDTHH:MM.',
            $timezone,
        );
    }

    public function time(string $field): string
    {
        $value = $this->data[$field] ?? '';
        if (!is_string($value) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $value) !== 1) {
            return $this->fail($field, 'Debe ser una hora con formato HH:MM.', '00:00');
        }

        return $value;
    }

    /**
     * @template T of BackedEnum
     * @param class-string<T> $enum
     * @return T
     */
    public function enum(string $field, string $enum): BackedEnum
    {
        $value = $this->data[$field] ?? null;
        $case = is_string($value) ? $enum::tryFrom($value) : null;
        if ($case === null) {
            $options = implode(', ', array_column($enum::cases(), 'value'));

            return $this->fail($field, "Debe ser uno de: {$options}.", $enum::cases()[0]);
        }

        return $case;
    }

    /**
     * @template T
     * @param T $fallback
     * @return T
     */
    public function fail(string $field, string $message, mixed $fallback = null): mixed
    {
        $this->errors[$field] ??= $message;

        return $fallback;
    }

    public function validate(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }

    private function parseDate(
        string $field,
        string $format,
        string $message,
        DateTimeZone $timezone,
    ): DateTimeImmutable {
        $value = $this->data[$field] ?? null;
        $date = is_string($value) && !str_contains($value, "\0")
            ? DateTimeImmutable::createFromFormat($format, $value, $timezone)
            : false;
        // La segunda condición descarta fechas que PHP "corrige", como el 31 de febrero.
        if ($date === false || $date->format(ltrim($format, '!')) !== $value) {
            return $this->fail($field, $message, new DateTimeImmutable('today', $timezone));
        }

        return $date;
    }
}
