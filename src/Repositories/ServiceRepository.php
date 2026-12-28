<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\Service;

final readonly class ServiceRepository
{
    public function __construct(private Database $db)
    {
    }

    /** @return list<Service> */
    public function all(bool $onlyActive): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM services WHERE is_active >= :min_active ORDER BY is_active DESC, name',
            ['min_active' => $onlyActive ? 1 : 0],
        );

        return array_map(Service::fromRow(...), $rows);
    }

    public function find(int $id): ?Service
    {
        $row = $this->db->fetchOne('SELECT * FROM services WHERE id = :id', ['id' => $id]);

        return $row === null ? null : Service::fromRow($row);
    }

    public function create(string $name, string $description, int $duration, string $price, bool $active): int
    {
        return $this->db->insert(
            'INSERT INTO services (name, description, duration_minutes, price, is_active)
             VALUES (:name, :description, :duration, :price, :active)',
            [
                'name' => $name,
                'description' => $description,
                'duration' => $duration,
                'price' => $price,
                'active' => $active,
            ],
        );
    }

    public function update(Service $service): void
    {
        $this->db->execute(
            'UPDATE services
             SET name = :name, description = :description, duration_minutes = :duration,
                 price = :price, is_active = :active
             WHERE id = :id',
            [
                'name' => $service->name,
                'description' => $service->description,
                'duration' => $service->durationMinutes,
                'price' => $service->price,
                'active' => $service->isActive,
                'id' => $service->id,
            ],
        );
    }
}
