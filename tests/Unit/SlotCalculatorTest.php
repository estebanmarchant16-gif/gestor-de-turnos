<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\TimeRange;
use App\Services\SlotCalculator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class SlotCalculatorTest extends TestCase
{
    public function testOffersOnlySlotsThatFitBeforeClosing(): void
    {
        self::assertSame(['09:00', '09:30', '10:00', '10:30', '11:00'], $this->starts(60));
    }

    public function testSkipsBusyRangesButAllowsAdjacentOnes(): void
    {
        $busy = [self::range('10:00', '10:30')];

        self::assertSame(['09:00', '10:30', '11:00'], $this->starts(60, $busy));
    }

    public function testSkipsPastSlots(): void
    {
        self::assertSame(['10:30', '11:00'], $this->starts(60, now: '10:00'));
    }

    public function testServiceLongerThanTheDayHasNoSlots(): void
    {
        self::assertSame([], $this->starts(240));
    }

    public function testStartsMustFollowTheGrid(): void
    {
        $calculator = new SlotCalculator(30);
        $open = self::range('09:00', '12:00');

        self::assertTrue($calculator->isOnGrid($open, self::at('10:30')));
        self::assertFalse($calculator->isOnGrid($open, self::at('10:10')));
    }

    /**
     * @param list<TimeRange> $busy
     * @return list<string>
     */
    private function starts(int $duration, array $busy = [], string $now = '08:00'): array
    {
        $slots = (new SlotCalculator(30))->freeSlots(self::range('09:00', '12:00'), $duration, $busy, self::at($now));

        return array_map(static fn (TimeRange $slot) => $slot->start->format('H:i'), $slots);
    }

    private static function range(string $start, string $end): TimeRange
    {
        return new TimeRange(self::at($start), self::at($end));
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-01-06 {$time}");
    }
}
