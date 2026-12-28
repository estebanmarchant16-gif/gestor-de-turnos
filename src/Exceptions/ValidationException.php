<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ValidationException extends HttpException
{
    /** @param array<string, string> $errors mensaje por campo */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(422, 'datos_invalidos', 'Revisa los datos marcados.');
    }
}
