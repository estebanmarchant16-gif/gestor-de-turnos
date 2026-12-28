<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\AppointmentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AppointmentStatusTest extends TestCase
{
    private const ALLOWED = [
        'pendiente' => ['confirmada', 'cancelada'],
        'confirmada' => ['completada', 'cancelada', 'no_asistio'],
        'completada' => [],
        'cancelada' => [],
        'no_asistio' => [],
    ];

    /** @return iterable<string, array{AppointmentStatus, AppointmentStatus, bool}> las 25 combinaciones */
    public static function everyPair(): iterable
    {
        foreach (AppointmentStatus::cases() as $from) {
            foreach (AppointmentStatus::cases() as $to) {
                $allowed = in_array($to->value, self::ALLOWED[$from->value], true);
                yield "{$from->value} a {$to->value}" => [$from, $to, $allowed];
            }
        }
    }

    #[DataProvider('everyPair')]
    public function testTransitions(AppointmentStatus $from, AppointmentStatus $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->canTransitionTo($to));
    }

    public function testFinalStates(): void
    {
        $final = array_filter(AppointmentStatus::cases(), static fn (AppointmentStatus $s) => $s->isFinal());

        self::assertEqualsCanonicalizing(
            [AppointmentStatus::Completed, AppointmentStatus::Cancelled, AppointmentStatus::NoShow],
            $final,
        );
    }
}
