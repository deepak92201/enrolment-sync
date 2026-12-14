<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests;

use EnrolmentSync\Database\Connection;
use EnrolmentSync\Database\Schema;
use EnrolmentSync\Import\ImportService;
use PDO;
use PHPUnit\Framework\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected PDO $pdo;

    /** @var list<string> */
    private array $tempFiles = [];

    /**
     * @return array<string, string>
     */
    public static function dbEnv(): array
    {
        return [
            'DB_HOST' => getenv('DB_HOST') ?: 'localhost',
            'DB_PORT' => getenv('DB_PORT') ?: '5432',
            'DB_USER' => getenv('DB_USER') ?: 'sync',
            'DB_PASSWORD' => getenv('DB_PASSWORD') ?: 'sync',
            'DB_NAME' => getenv('TEST_DB_NAME') ?: 'sync_test',
        ];
    }

    protected function setUp(): void
    {
        $env = self::dbEnv();
        $admin = Connection::create(['DB_NAME' => 'postgres'] + $env);
        $exists = $admin->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
        $exists->execute([$env['DB_NAME']]);
        if ($exists->fetchColumn() === false) {
            $admin->exec('CREATE DATABASE ' . $env['DB_NAME']);
        }

        $this->pdo = Connection::create($env);
        Schema::create($this->pdo);
        $this->pdo->exec('TRUNCATE enrolments RESTART IDENTITY');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
    }

    /**
     * @param list<array<string, string>> $rows each row overrides the defaults of validRow()
     */
    protected function csvFile(array $rows, string $suffix = ''): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sync');
        $this->tempFiles[] = $path;
        $out = fopen($path, 'wb');
        fputcsv($out, array_keys(self::validRow()), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_values(array_merge(self::validRow(), $row)), ',', '"', '');
        }
        fclose($out);
        if ($suffix !== '') {
            file_put_contents($path, $suffix, FILE_APPEND);
        }

        return $path;
    }

    /**
     * @return array<string, string>
     */
    protected static function validRow(): array
    {
        return [
            'email' => 'a@example.com',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'course_code' => 'CS101',
            'role' => 'student',
            'starts_at' => '2026-03-01T09:00:00',
            'ends_at' => '2026-11-01T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-02-01T08:00:00',
        ];
    }

    /**
     * @param list<array<string, string>> $rows
     * @return array<int, string> line => "action/reason"
     */
    protected function preview(array $rows): array
    {
        return $this->classify($this->csvFile($rows));
    }

    /**
     * @return array<int, string>
     */
    protected function classify(string $path): array
    {
        $result = [];
        foreach ((new ImportService($this->pdo))->preview($path) as $row) {
            $result[$row->line] = $row->action->value . '/' . $row->reason->value;
        }

        return $result;
    }

    /**
     * @param list<array<string, string>> $rows
     * @return array<int, string>
     */
    protected function import(array $rows): array
    {
        $result = [];
        (new ImportService($this->pdo))->apply(
            $this->csvFile($rows),
            function ($row) use (&$result): void {
                $result[$row->line] = $row->action->value . '/' . $row->reason->value;
            }
        );

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function stored(string $email, string $course = 'CS101', string $role = 'student'): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT first_name, last_name, status,
                    to_char(starts_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS') AS starts_at,
                    to_char(source_updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS') AS source_updated_at
             FROM enrolments WHERE email = ? AND course_code = ? AND role = ?"
        );
        $statement->execute([$email, $course, $role]);

        return $statement->fetch() ?: null;
    }

    protected function rowCount(): int
    {
        return (int) $this->pdo->query('SELECT count(*) FROM enrolments')->fetchColumn();
    }
}
