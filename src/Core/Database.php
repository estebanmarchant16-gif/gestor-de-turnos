<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use PDO;
use PDOStatement;
use Throwable;

/** Envoltura fina sobre PDO: toda consulta pasa por una sentencia preparada. */
final readonly class Database
{
    public function __construct(private PDO $pdo)
    {
    }

    public static function connect(Config $config): self
    {
        $pdo = new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $config->dbHost,
                $config->dbPort,
                $config->dbName,
            ),
            $config->dbUser,
            $config->dbPassword,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );

        $db = new self($pdo);
        // CURRENT_TIMESTAMP debe hablar en la misma zona horaria que la aplicación.
        $db->execute('SET time_zone = :offset', [
            'offset' => (new DateTimeImmutable('now', $config->timezone))->format('P'),
        ]);

        return $db;
    }

    /**
     * @param array<string, scalar|null> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return array_values($this->run($sql, $params)->fetchAll());
    }

    /**
     * @param array<string, scalar|null> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string, scalar|null> $params */
    public function fetchInt(string $sql, array $params = []): int
    {
        return (int) $this->run($sql, $params)->fetchColumn();
    }

    /** @param array<string, scalar|null> $params */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /** @param array<string, scalar|null> $params */
    public function insert(string $sql, array $params): int
    {
        $this->run($sql, $params);

        return (int) $this->pdo->lastInsertId();
    }

    /** Ejecuta un script SQL propio, sin datos externos. Solo lo usan las migraciones. */
    public function runScript(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param array<string, scalar|null> $params */
    private function run(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value, match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }
        $statement->execute();

        return $statement;
    }
}
