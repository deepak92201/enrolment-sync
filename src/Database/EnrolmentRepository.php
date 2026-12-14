<?php

declare(strict_types=1);

namespace EnrolmentSync\Database;

use EnrolmentSync\Domain\Enrolment;
use PDO;

final class EnrolmentRepository
{
    public const ADVISORY_LOCK_KEY = 727401;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param list<Enrolment> $enrolments
     * @return array<string, array<string, mixed>> stored rows indexed by self::key()
     */
    public function findStored(array $enrolments): array
    {
        if ($enrolments === [] || !$this->schemaExists()) {
            return [];
        }
        $keys = array_map(
            static fn (Enrolment $e): array => ['email' => $e->email, 'course_code' => $e->courseCode, 'role' => $e->role],
            $enrolments
        );
        $statement = $this->pdo->prepare(
            'SELECT e.email, e.course_code, e.role, e.first_name, e.last_name, e.status,
                    EXTRACT(EPOCH FROM e.starts_at)::bigint AS starts_at,
                    EXTRACT(EPOCH FROM e.ends_at)::bigint AS ends_at,
                    EXTRACT(EPOCH FROM e.source_updated_at)::bigint AS source_updated_at
             FROM jsonb_to_recordset(CAST(:keys AS jsonb)) AS k(email text, course_code text, role text)
             JOIN enrolments e ON e.email = k.email AND e.course_code = k.course_code AND e.role = k.role'
        );
        $statement->execute(['keys' => json_encode($keys, JSON_THROW_ON_ERROR)]);

        $stored = [];
        foreach ($statement->fetchAll() as $row) {
            $stored[self::key($row['email'], $row['course_code'], $row['role'])] = $row;
        }

        return $stored;
    }

    /**
     * @param list<Enrolment> $enrolments distinct identities only
     */
    public function upsert(array $enrolments): void
    {
        if ($enrolments === []) {
            return;
        }
        $rows = array_map(static fn (Enrolment $e): array => [
            'email' => $e->email,
            'first_name' => $e->firstName,
            'last_name' => $e->lastName,
            'course_code' => $e->courseCode,
            'role' => $e->role,
            'starts_at' => $e->startsAt,
            'ends_at' => $e->endsAt,
            'status' => $e->status,
            'source_updated_at' => $e->sourceUpdatedAt,
        ], $enrolments);

        $statement = $this->pdo->prepare(
            'INSERT INTO enrolments
                 (email, first_name, last_name, course_code, role, starts_at, ends_at, status, source_updated_at)
             SELECT r.email, r.first_name, r.last_name, r.course_code, r.role,
                    to_timestamp(r.starts_at), to_timestamp(r.ends_at), r.status, to_timestamp(r.source_updated_at)
             FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS r(
                 email text, first_name text, last_name text, course_code text, role text,
                 starts_at bigint, ends_at bigint, status text, source_updated_at bigint)
             ORDER BY r.email, r.course_code, r.role
             ON CONFLICT (email, course_code, role) DO UPDATE SET
                 first_name = EXCLUDED.first_name,
                 last_name = EXCLUDED.last_name,
                 starts_at = EXCLUDED.starts_at,
                 ends_at = EXCLUDED.ends_at,
                 status = EXCLUDED.status,
                 source_updated_at = EXCLUDED.source_updated_at,
                 updated_at = now()
             WHERE enrolments.source_updated_at <= EXCLUDED.source_updated_at'
        );
        $statement->execute(['rows' => json_encode($rows, JSON_THROW_ON_ERROR)]);
    }

    public function schemaExists(): bool
    {
        return $this->pdo->query("SELECT to_regclass('enrolments') IS NOT NULL")->fetchColumn() === true;
    }

    public function lockImports(int $timeoutMs): void
    {
        $this->pdo->exec('SET LOCAL lock_timeout = ' . $timeoutMs);
        $this->pdo->exec('SELECT pg_advisory_xact_lock(' . self::ADVISORY_LOCK_KEY . ')');
    }

    public static function key(string $email, string $courseCode, string $role): string
    {
        return $email . "\0" . $courseCode . "\0" . $role;
    }
}
