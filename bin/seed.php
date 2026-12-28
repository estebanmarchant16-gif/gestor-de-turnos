<?php

declare(strict_types=1);

/*
 * Carga los datos de demostración si la base está vacía.
 * Con --fresh borra todo, vuelve a crear las tablas y los carga de nuevo.
 */

use App\Core\Database;
use App\Core\Migrator;
use App\Core\SystemClock;
use Database\Seeders\DemoSeeder;

$config = require __DIR__ . '/../config/bootstrap.php';
$db = Database::connect($config);

if (in_array('--fresh', $argv, true)) {
    $migrator = new Migrator($db, __DIR__ . '/../database/migrations');
    $migrator->reset();
    $migrator->migrate();
}

if ($db->fetchInt('SELECT COUNT(*) FROM users') > 0) {
    echo "Ya hay datos cargados; no se cambió nada. Usa --fresh para borrarlos y empezar de cero.\n";
    exit(0);
}

(new DemoSeeder($db, $config->timezone))->run((new SystemClock($config->timezone))->now());
echo "Datos de demostración cargados.\n";
