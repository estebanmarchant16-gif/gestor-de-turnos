<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\TimeRange;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeRangeTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function rangesComparedWithTenToEleven(): iterable
    {
        yield 'idéntico' => ['10:00', '11:00', true];
        yield 'empieza antes y termina dentro' => ['09:30', '10:30', true];
        yield 'empieza dentro y termina después' => ['10:30', '11:30', true];
        yield 'contenido' => ['10:15', '10:45', true];
        yield 'lo contiene' => ['09:00', '12:00', true];
        yield 'termina justo cuando empieza' => ['09:00', '10:00', false];
        yield 'empieza justo cuando termina' => ['11:00', '12:00', false];
        yield 'mucho antes' => ['07:00', '08:00', false];
    }

    #[DataProvider('rangesComparedWithTenToEleven')]
    public function testDetectsOverlaps(string $start, string $end, bool $expected): void
    {
        $base = self::range('10:00', '11:00');
        $other = self::range($start, $end);

        self::assertSame($expected, $base->overlaps($other));
        self::assertSame($expected, $other->overlaps($base), 'El solapamiento debe ser simétrico.');
    }

    public function testRejectsEmptyRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::range('10:00', '10:00');
    }

    private static function range(string $start, string $end): TimeRange
    {
        return new TimeRange(new DateTimeImmutable("2026-01-06 {$start}"), new DateTimeImmutable("2026-01-06 {$end}"));
    }
}
