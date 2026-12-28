<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\BlockedPeriod;
use App\Models\BusinessDay;
use App\Models\TimeRange;
use DateTimeImmutable;
use DateTimeZone;

/** Horario semanal y bloqueos puntuales. */
final readonly class ScheduleRepository
{
    private const DATETIME = 'Y-m-d H:i:s';

    public function __construct(private Database $db, private DateTimeZone $timezone)
    {
    }

    /** @return list<BusinessDay> */
    public function week(): array
    {
        return array_map(
            BusinessDay::fromRow(...),
            $this->db->fetchAll('SELECT * FROM business_hours ORDER BY day_of_week'),
        );
    }

    public function day(int $dayOfWeek): ?BusinessDay
    {
        $row = $this->db->fetchOne('SELECT * FROM business_hours WHERE day_of_week = :day', ['day' => $dayOfWeek]);

        return $row === null ? null : BusinessDay::fromRow($row);
    }

    public function saveDay(BusinessDay $day): void
    {
        $this->db->execute(
            'INSERT INTO business_hours (day_of_week, start_time, end_time, is_open)
             VALUES (:day, :start, :end, :open)
             ON DUPLICATE KEY UPDATE start_time = :new_start, end_time = :new_end, is_open = :new_open',
            [
                'day' => $day->dayOfWeek,
                'start' => $day->startTime,
                'end' => $day->endTime,
                'open' => $day->isOpen,
                'new_start' => $day->startTime,
                'new_end' => $day->endTime,
                'new_open' => $day->isOpen,
            ],
        );
    }

    /** @return list<BlockedPeriod> bloqueos que no han terminado */
    public function blocksEndingAfter(DateTimeImmutable $moment): array
    {
        $rows = $this->db->fetchAll(
            'SELECT b.*, p.name AS professional_name
             FROM blocked_periods b
             LEFT JOIN professionals p ON p.id = b.professional_id
             WHERE b.ends_at > :moment
             ORDER BY b.starts_at, b.id',
            ['moment' => $moment->format(self::DATETIME)],
        );

        return array_map(fn (array $row) => BlockedPeriod::fromRow($row, $this->timezone), $rows);
    }

    /** @return list<TimeRange> bloqueos del local o del profesional que tocan el intervalo */
    public function blocksOverlapping(int $professionalId, TimeRange $range): array
    {
        $rows = $this->db->fetchAll(
            'SELECT starts_at, ends_at
             FROM blocked_periods
             WHERE (professional_id IS NULL OR professional_id = :professional)
               AND starts_at < :range_end AND ends_at > :range_start',
            [
                'professional' => $professionalId,
                'range_end' => $range->end->format(self::DATETIME),
                'range_start' => $range->start->format(self::DATETIME),
            ],
        );

        return array_map(fn (array $row) => new TimeRange(
            new DateTimeImmutable($row['starts_at'], $this->timezone),
            new DateTimeImmutable($row['ends_at'], $this->timezone),
        ), $rows);
    }

    public function createBlock(?int $professionalId, TimeRange $range, string $reason): int
    {
        return $this->db->insert(
            'INSERT INTO blocked_periods (professional_id, starts_at, ends_at, reason)
             VALUES (:professional, :starts_at, :ends_at, :reason)',
            [
                'professional' => $professionalId,
                'starts_at' => $range->start->format(self::DATETIME),
                'ends_at' => $range->end->format(self::DATETIME),
                'reason' => $reason,
            ],
        );
    }

    public function deleteBlock(int $id): bool
    {
        return $this->db->execute('DELETE FROM blocked_periods WHERE id = :id', ['id' => $id]) > 0;
    }
}
