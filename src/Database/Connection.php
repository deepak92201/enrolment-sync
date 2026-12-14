<?php

declare(strict_types=1);

namespace EnrolmentSync\Database;

use EnrolmentSync\Import\ImportException;
use PDO;
use PDOException;

final class Connection
{
    /**
     * @param array<string, string> $env
     */
    public static function create(array $env): PDO
    {
        $host = $env['DB_HOST'] ?? 'localhost';
        $port = $env['DB_PORT'] ?? '5432';
        $name = $env['DB_NAME'] ?? 'sync';
        $dsn = "pgsql:host={$host};port={$port};dbname={$name}";

        try {
            $pdo = new PDO($dsn, $env['DB_USER'] ?? 'sync', $env['DB_PASSWORD'] ?? 'sync', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET TIME ZONE 'UTC'");
        } catch (PDOException $e) {
            throw new ImportException("Cannot connect to PostgreSQL at {$host}:{$port}/{$name}: " . $e->getMessage(), 0, $e);
        }

        return $pdo;
    }
}
