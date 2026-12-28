<?php

declare(strict_types=1);

namespace App\Core;

/** Aplica en orden los archivos de database/migrations que falten. */
final readonly class Migrator
{
    public function __construct(private Database $db, private string $directory)
    {
    }

    /** @return list<string> migraciones aplicadas en esta ejecución */
    public function migrate(): array
    {
        $this->db->runScript(
            'CREATE TABLE IF NOT EXISTS migrations (
                name VARCHAR(190) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $done = array_column($this->db->fetchAll('SELECT name FROM migrations'), 'name');
        $applied = [];

        $files = glob($this->directory . '/*.sql') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            // Una sentencia por vez, para que un error en cualquiera de ellas se informe.
            foreach (preg_split('/;\s*$/m', (string) file_get_contents($file)) ?: [] as $statement) {
                if (trim($statement) !== '') {
                    $this->db->runScript($statement);
                }
            }
            $this->db->execute('INSERT INTO migrations (name) VALUES (:name)', ['name' => $name]);
            $applied[] = $name;
        }

        return $applied;
    }

    /** Borra todas las tablas de la aplicación. */
    public function reset(): void
    {
        $this->db->runScript(
            'DROP TABLE IF EXISTS appointment_status_logs, appointments, blocked_periods,
                business_hours, professionals, services, users, login_attempts, migrations'
        );
    }
}
