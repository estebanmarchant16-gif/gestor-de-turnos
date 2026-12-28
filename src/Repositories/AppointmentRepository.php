<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\Appointment;
use App\Models\AppointmentFilter;
use App\Models\AppointmentStatus;
use App\Models\TimeRange;
use DateTimeImmutable;
use DateTimeZone;

final readonly class AppointmentRepository
{
    private const DATETIME = 'Y-m-d H:i:s';

    private const SELECT = <<<'SQL'
        SELECT a.*, u.name AS client_name, u.email AS client_email,
               s.name AS service_name, p.name AS professional_name
        FROM appointments a
        JOIN users u ON u.id = a.user_id
        JOIN services s ON s.id = a.service_id
        JOIN professionals p ON p.id = a.professional_id
        SQL;

    public function __construct(private Database $db, private DateTimeZone $timezone)
    {
    }

    public function find(int $id): ?Appointment
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE a.id = :id', ['id' => $id]);

        return $row === null ? null : Appointment::fromRow($row, $this->timezone);
    }

    /** Lee el turno y lo bloquea hasta el fin de la transacción. */
    public function lock(int $id): ?Appointment
    {
        $this->db->fetchOne('SELECT id FROM appointments WHERE id = :id FOR UPDATE', ['id' => $id]);

        return $this->find($id);
    }

    /**
     * Turnos activos (pendientes o confirmados) que se solapan con el intervalo.
     * Sin profesional, busca en todas las agendas.
     *
     * @return list<TimeRange>
     */
    public function activeOverlapping(?int $professionalId, TimeRange $range): array
    {
        $params = [
            'range_end' => $range->end->format(self::DATETIME),
            'range_start' => $range->start->format(self::DATETIME),
        ];
        $where = '';
        if ($professionalId !== null) {
            $where = 'AND professional_id = :professional';
            $params['professional'] = $professionalId;
        }

        $rows = $this->db->fetchAll(
            "SELECT starts_at, ends_at
             FROM appointments
             WHERE status IN ('pendiente', 'confirmada')
               AND starts_at < :range_end AND ends_at > :range_start
               {$where}",
            $params,
        );

        return array_map(fn (array $row) => new TimeRange(
            new DateTimeImmutable($row['starts_at'], $this->timezone),
            new DateTimeImmutable($row['ends_at'], $this->timezone),
        ), $rows);
    }

    /** @return array{items: list<Appointment>, total: int} */
    public function search(AppointmentFilter $filter): array
    {
        $conditions = [];
        $params = [];
        $add = static function (string $condition, array $values) use (&$conditions, &$params): void {
            $conditions[] = $condition;
            $params = [...$params, ...$values];
        };

        if ($filter->userId !== null) {
            $add('a.user_id = :user', ['user' => $filter->userId]);
        }
        if ($filter->from !== null) {
            $add('a.starts_at >= :from_date', ['from_date' => $filter->from->format(self::DATETIME)]);
        }
        if ($filter->to !== null) {
            $add('a.starts_at < :to_date', ['to_date' => $filter->to->modify('+1 day')->format(self::DATETIME)]);
        }
        if ($filter->status !== null) {
            $add('a.status = :status', ['status' => $filter->status->value]);
        }
        if ($filter->serviceId !== null) {
            $add('a.service_id = :service', ['service' => $filter->serviceId]);
        }
        if ($filter->professionalId !== null) {
            $add('a.professional_id = :professional', ['professional' => $filter->professionalId]);
        }
        if ($filter->client !== null) {
            $like = '%' . addcslashes($filter->client, '\\%_') . '%';
            $add('(u.name LIKE :client_name OR u.email LIKE :client_email)', [
                'client_name' => $like,
                'client_email' => $like,
            ]);
        }

        // Solo se concatenan fragmentos fijos de esta clase; los valores van siempre como parámetros.
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $direction = $filter->newestFirst ? 'DESC' : 'ASC';

        $total = $this->db->fetchInt(
            'SELECT COUNT(*) FROM appointments a JOIN users u ON u.id = a.user_id' . $where,
            $params,
        );
        $rows = $this->db->fetchAll(
            self::SELECT . $where . " ORDER BY a.starts_at {$direction}, a.id {$direction} LIMIT :limit OFFSET :offset",
            [...$params, 'limit' => $filter->perPage, 'offset' => ($filter->page - 1) * $filter->perPage],
        );

        return [
            'items' => array_map(fn (array $row) => Appointment::fromRow($row, $this->timezone), $rows),
            'total' => $total,
        ];
    }

    public function create(int $userId, int $serviceId, int $professionalId, TimeRange $range, string $notes): int
    {
        return $this->db->insert(
            'INSERT INTO appointments (user_id, service_id, professional_id, starts_at, ends_at, status, notes)
             VALUES (:user, :service, :professional, :starts_at, :ends_at, :status, :notes)',
            [
                'user' => $userId,
                'service' => $serviceId,
                'professional' => $professionalId,
                'starts_at' => $range->start->format(self::DATETIME),
                'ends_at' => $range->end->format(self::DATETIME),
                'status' => AppointmentStatus::Pending->value,
                'notes' => $notes,
            ],
        );
    }

    public function updateStatus(int $id, AppointmentStatus $status): void
    {
        $this->db->execute(
            'UPDATE appointments SET status = :status WHERE id = :id',
            ['status' => $status->value, 'id' => $id],
        );
    }

    public function logStatusChange(
        int $appointmentId,
        int $changedBy,
        ?AppointmentStatus $from,
        AppointmentStatus $to,
        ?string $reason,
    ): void {
        $this->db->insert(
            'INSERT INTO appointment_status_logs (appointment_id, changed_by, from_status, to_status, reason)
             VALUES (:appointment, :changed_by, :from_status, :to_status, :reason)',
            [
                'appointment' => $appointmentId,
                'changed_by' => $changedBy,
                'from_status' => $from?->value,
                'to_status' => $to->value,
                'reason' => $reason,
            ],
        );
    }

    /** @return list<array<string, mixed>> */
    public function history(int $appointmentId): array
    {
        return $this->db->fetchAll(
            "SELECT l.from_status, l.to_status, l.reason, u.name AS changed_by,
                    DATE_FORMAT(l.created_at, '%Y-%m-%dT%H:%i') AS created_at
             FROM appointment_status_logs l
             JOIN users u ON u.id = l.changed_by
             WHERE l.appointment_id = :id
             ORDER BY l.id",
            ['id' => $appointmentId],
        );
    }
}
