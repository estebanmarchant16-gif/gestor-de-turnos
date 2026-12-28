<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** Permite fijar la hora actual en las pruebas. */
interface Clock
{
    public function now(): DateTimeImmutable;
}
