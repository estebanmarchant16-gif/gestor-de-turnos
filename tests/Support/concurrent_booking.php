<?php

declare(strict_types=1);

/*
 * Proceso auxiliar de ConcurrencyTest: espera hasta el instante indicado y reserva.
 * Uso: php concurrent_booking.php <cliente> <servicio> <profesional> <instante>
 */

use App\Core\Application;
use App\Core\Database;
use App\Core\Request;
use Tests\Support\ApiTestCase;
use Tests\Support\ArraySession;
use Tests\Support\FrozenClock;

require __DIR__ . '/../../vendor/autoload.php';

[, $clientId, $serviceId, $professionalId, $startAt] = $argv;

$config = ApiTestCase::configForTests();
$session = new ArraySession();
$session->login((int) $clientId);
$app = new Application(
    $config,
    Database::connect($config),
    $session,
    new FrozenClock(new DateTimeImmutable('2026-01-05 08:00', $config->timezone)),
);

time_sleep_until((float) $startAt);

echo $app->handle(new Request('POST', '/api/appointments', body: [
    'service_id' => (int) $serviceId,
    'professional_id' => (int) $professionalId,
    'starts_at' => '2026-01-06T10:00',
], headers: ['x-csrf-token' => $session->csrfToken()]))->status;
