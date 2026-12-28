<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Env;

require __DIR__ . '/../vendor/autoload.php';

$config = Config::fromEnv(Env::load(__DIR__ . '/../.env'));
date_default_timezone_set($config->timezone->getName());

return $config;
