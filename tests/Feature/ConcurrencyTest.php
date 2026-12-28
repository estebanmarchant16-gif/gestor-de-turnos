<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

final class ConcurrencyTest extends ApiTestCase
{
    private const PROCESSES = 8;

    /** Varios procesos, cada uno con su conexión, piden el mismo horario en el mismo instante. */
    public function testOnlyOneOfManySimultaneousBookingsSucceeds(): void
    {
        $startAt = microtime(true) + 1.0;
        $running = [];
        for ($i = 0; $i < self::PROCESSES; $i++) {
            $process = proc_open([
                PHP_BINARY,
                __DIR__ . '/../Support/concurrent_booking.php',
                (string) ($i % 2 === 0 ? $this->clientId : $this->otherClientId),
                (string) $this->serviceId,
                (string) $this->professionalId,
                sprintf('%.4F', $startAt),
            ], [1 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $running[] = [$process, $pipes[1]];
        }

        $statuses = [];
        foreach ($running as [$process, $output]) {
            $statuses[] = stream_get_contents($output);
            proc_close($process);
        }
        sort($statuses);

        self::assertSame(['201', ...array_fill(0, self::PROCESSES - 1, '409')], $statuses);
        self::assertSame(1, self::$db->fetchInt('SELECT COUNT(*) FROM appointments'));
    }
}
