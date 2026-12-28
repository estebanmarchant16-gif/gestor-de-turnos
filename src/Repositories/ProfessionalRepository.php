<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\Professional;

final readonly class ProfessionalRepository
{
    public function __construct(private Database $db)
    {
    }

    /** @return list<Professional> */
    public function all(bool $onlyActive): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM professionals WHERE is_active >= :min_active ORDER BY is_active DESC, name',
            ['min_active' => $onlyActive ? 1 : 0],
        );

        return array_map(Professional::fromRow(...), $rows);
    }

    public function find(int $id): ?Professional
    {
        $row = $this->db->fetchOne('SELECT * FROM professionals WHERE id = :id', ['id' => $id]);

        return $row === null ? null : Professional::fromRow($row);
    }

    /**
     * Bloquea la agenda del profesional hasta el fin de la transacción.
     * Quien intente reservar con la misma persona espera aquí su turno.
     */
    public function lock(int $id): ?Professional
    {
        $row = $this->db->fetchOne('SELECT * FROM professionals WHERE id = :id FOR UPDATE', ['id' => $id]);

        return $row === null ? null : Professional::fromRow($row);
    }

    /** Bloquea todas las agendas, siempre en el mismo orden para no provocar interbloqueos. */
    public function lockAll(): void
    {
        $this->db->fetchAll('SELECT id FROM professionals ORDER BY id FOR UPDATE');
    }

    public function create(string $name, bool $active): int
    {
        return $this->db->insert(
            'INSERT INTO professionals (name, is_active) VALUES (:name, :active)',
            ['name' => $name, 'active' => $active],
        );
    }

    public function update(Professional $professional): void
    {
        $this->db->execute(
            'UPDATE professionals SET name = :name, is_active = :active WHERE id = :id',
            ['name' => $professional->name, 'active' => $professional->isActive, 'id' => $professional->id],
        );
    }
}
