<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Config;
use App\Core\Database;
use App\Core\NativeSession;
use App\Core\Request;
use App\Core\Response;
use App\Core\SystemClock;
use App\Middleware\HandleErrors;

/** @var Config $config */
$config = require __DIR__ . '/../config/bootstrap.php';

// Los avisos de PHP van al registro de errores, nunca mezclados con la respuesta.
ini_set('display_errors', '0');

try {
    $request = Request::fromGlobals($config->clientIpHeader);
    if ($request->isApi()) {
        $app = new Application(
            $config,
            Database::connect($config),
            new NativeSession($config->secureCookies),
            new SystemClock($config->timezone),
        );
        $response = $app->handle($request);
    } else {
        // La interfaz decide en el navegador qué pantalla mostrar para cada ruta.
        $response = Response::html((string) file_get_contents(__DIR__ . '/../resources/app.html'));
    }
} catch (Throwable $e) {
    $response = HandleErrors::render($e, $config->debug);
}

$response->send();
