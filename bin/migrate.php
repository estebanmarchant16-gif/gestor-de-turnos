<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Migrator;

$config = require __DIR__ . '/../config/bootstrap.php';

$applied = (new Migrator(Database::connect($config), __DIR__ . '/../database/migrations'))->migrate();
echo $applied === []
    ? "La base de datos ya está al día.\n"
    : 'Migraciones aplicadas: ' . implode(', ', $applied) . "\n";
