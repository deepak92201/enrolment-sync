<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Import\ImportService;
use EnrolmentSync\Tests\DatabaseTestCase;

final class ImportTest extends DatabaseTestCase
{
    public function testValidRowsAreCreatedInAnEmptyDatabase(): void
    {
        $result = $this->preview([
            ['email' => 'a@example.com'],
            ['email' => 'b@example.com'],
        ]);

        self::assertSame([1 => 'create/ok', 2 => 'create/ok'], $result);
    }

    public function testInvalidRowsAreSkippedWithTheirRowNumber(): void
    {
        $result = $this->preview([
            ['email' => 'ok@example.com'],
            ['email' => 'john@example.com@example.com'],
            ['email' => 'b@example.com', 'last_name' => ''],
            ['email' => 'c@example.com', 'starts_at' => 'nope'],
            ['email' => 'd@example.com', 'starts_at' => '2026-05-01T09:00:00', 'ends_at' => '2026-04-01T09:00:00'],
        ]);

        self::assertSame([
            1 => 'create/ok',
            2 => 'skip/invalid_email',
            3 => 'skip/missing_field',
            4 => 'skip/bad_date',
            5 => 'skip/ends_before_start',
        ], $result);
    }

    public function testExactDuplicateInFileIsSkippedAndFirstOccurrenceWins(): void
    {
        $result = $this->import([
            ['first_name' => 'First'],
            ['first_name' => 'Second', 'email' => 'A@EXAMPLE.COM'],
        ]);

        self::assertSame([1 => 'create/ok', 2 => 'skip/duplicate_in_file'], $result);
        self::assertSame('First', $this->stored('a@example.com')['first_name']);
    }

    public function testLaterDuplicateWithOlderSourceTimestampIsStale(): void
    {
        $result = $this->preview([
            ['source_updated_at' => '2026-02-10T08:00:00'],
            ['source_updated_at' => '2026-02-01T08:00:00'],
        ]);

        self::assertSame([1 => 'create/ok', 2 => 'skip/stale_source'], $result);
    }

    public function testLaterDuplicateWithNewerSourceTimestampIsStillADuplicate(): void
    {
        $result = $this->preview([
            ['source_updated_at' => '2026-02-01T08:00:00'],
            ['source_updated_at' => '2026-02-10T08:00:00'],
        ]);

        self::assertSame([1 => 'create/ok', 2 => 'skip/duplicate_in_file'], $result);
    }

    public function testSameEmailAndCourseWithDifferentRolesIsAConflictForEveryRow(): void
    {
        $result = $this->import([
            ['email' => 'user15@example.com', 'course_code' => 'ENG120', 'role' => 'assistant'],
            ['email' => 'USER15@EXAMPLE.COM', 'course_code' => 'ENG120', 'role' => 'teacher'],
            ['email' => 'user15@example.com', 'course_code' => 'ENG120', 'role' => 'assistant'],
            ['email' => 'user15@example.com', 'course_code' => 'BIO150', 'role' => 'teacher'],
        ]);

        self::assertSame([
            1 => 'conflict/role_conflict_in_file',
            2 => 'conflict/role_conflict_in_file',
            3 => 'conflict/role_conflict_in_file',
            4 => 'create/ok',
        ], $result);
        self::assertSame(1, $this->rowCount());
    }

    public function testInvalidRowDoesNotTakePartInDuplicateOrConflictChecks(): void
    {
        $result = $this->preview([
            ['role' => 'student'],
            ['role' => 'teacher', 'last_name' => ''],
            ['role' => 'student', 'starts_at' => 'bad'],
        ]);

        self::assertSame([1 => 'create/ok', 2 => 'skip/missing_field', 3 => 'skip/bad_date'], $result);
    }

    public function testIdenticalStoredRecordIsUnchanged(): void
    {
        $this->import([[]]);

        self::assertSame([1 => 'unchanged/ok'], $this->preview([[]]));
    }

    public function testChangedRecordIsUpdated(): void
    {
        $this->import([[]]);
        $result = $this->import([['status' => 'suspended', 'source_updated_at' => '2026-02-02T08:00:00']]);

        self::assertSame([1 => 'update/ok'], $result);
        self::assertSame('suspended', $this->stored('a@example.com')['status']);
    }

    public function testNewerSourceTimestampWithIdenticalDataIsStillRecorded(): void
    {
        $this->import([[]]);
        $result = $this->import([['source_updated_at' => '2026-02-05T08:00:00']]);

        self::assertSame([1 => 'update/ok'], $result);
        self::assertSame('2026-02-04T19:00:00', $this->stored('a@example.com')['source_updated_at']);
    }

    public function testIncomingStaleSourceNeverOverwritesStoredData(): void
    {
        $this->import([['first_name' => 'Newest', 'source_updated_at' => '2026-02-10T08:00:00']]);
        $result = $this->import([['first_name' => 'Older', 'status' => 'suspended', 'source_updated_at' => '2026-02-01T08:00:00']]);

        self::assertSame([1 => 'skip/stale_source'], $result);
        $stored = $this->stored('a@example.com');
        self::assertSame('Newest', $stored['first_name']);
        self::assertSame('active', $stored['status']);
    }

    public function testEqualSourceTimestampWithDifferentDataUpdatesBecauseTheFileIsTheSourceOfTruth(): void
    {
        $this->import([[]]);

        self::assertSame([1 => 'update/ok'], $this->import([['last_name' => 'Byron']]));
        self::assertSame('Byron', $this->stored('a@example.com')['last_name']);
    }

    public function testSavedValuesAreNormalisedAndTimestampsAreUtc(): void
    {
        $this->import([['email' => ' A@Example.COM ', 'first_name' => 'ada', 'last_name' => "O'BRIEN", 'course_code' => 'cs101']]);

        $stored = $this->stored('a@example.com');
        self::assertSame('Ada', $stored['first_name']);
        self::assertSame("O'Brien", $stored['last_name']);
        self::assertSame('2026-02-28T20:00:00', $stored['starts_at']);
    }

    public function testImportingTheSameFileTwiceChangesNothingTheSecondTime(): void
    {
        $rows = [
            ['email' => 'a@example.com'],
            ['email' => 'b@example.com', 'role' => 'teacher'],
            ['email' => 'bad'],
        ];
        $this->import($rows);
        $before = $this->pdo->query('SELECT * FROM enrolments ORDER BY id')->fetchAll();

        $second = $this->import($rows);

        self::assertSame([1 => 'unchanged/ok', 2 => 'unchanged/ok', 3 => 'skip/invalid_email'], $second);
        self::assertSame($before, $this->pdo->query('SELECT * FROM enrolments ORDER BY id')->fetchAll());
    }

    public function testDryRunDoesNotModifyTheDatabase(): void
    {
        $this->import([['email' => 'a@example.com']]);
        $before = $this->pdo->query('SELECT * FROM enrolments ORDER BY id')->fetchAll();

        $result = $this->preview([
            ['email' => 'a@example.com', 'status' => 'suspended', 'source_updated_at' => '2026-03-01T08:00:00'],
            ['email' => 'new@example.com'],
        ]);

        self::assertSame([1 => 'update/ok', 2 => 'create/ok'], $result);
        self::assertSame($before, $this->pdo->query('SELECT * FROM enrolments ORDER BY id')->fetchAll());
    }

    public function testRowNumbersAreOneBasedAndIgnoreTheHeader(): void
    {
        $result = $this->preview([[], ['email' => 'x'], ['email' => 'b@example.com']]);

        self::assertSame([1, 2, 3], array_keys($result));
        self::assertSame('skip/invalid_email', $result[2]);
    }

    public function testRowsAreReportedInFileOrderAcrossChunkBoundaries(): void
    {
        $rows = [];
        for ($i = 1; $i <= 2500; $i++) {
            $rows[] = ['email' => "u{$i}@example.com"];
        }
        $result = $this->import($rows);

        self::assertSame(range(1, 2500), array_keys($result));
        self::assertSame(2500, $this->rowCount());
    }

    public function testDatabaseErrorRollsBackTheWholeImport(): void
    {
        $this->pdo->exec('ALTER TABLE enrolments ADD CONSTRAINT no_banned CHECK (first_name <> \'Banned\')');

        try {
            $this->expectException(\EnrolmentSync\Import\ImportException::class);
            $this->import([['email' => 'a@example.com'], ['email' => 'b@example.com', 'first_name' => 'Banned']]);
        } finally {
            $this->pdo->exec('ALTER TABLE enrolments DROP CONSTRAINT no_banned');
            self::assertSame(0, $this->rowCount());
        }
    }

    public function testMissingFileRaisesAnImportException(): void
    {
        $this->expectException(\EnrolmentSync\Import\ImportException::class);
        iterator_to_array((new ImportService($this->pdo))->preview('/nonexistent.csv'));
    }

    public function testDryRunAgainstADatabaseWithoutTheTableTreatsItAsEmpty(): void
    {
        $this->pdo->exec('DROP TABLE enrolments');

        try {
            self::assertSame([1 => 'create/ok'], $this->preview([[]]));
            self::assertFalse((bool) $this->pdo->query("SELECT to_regclass('enrolments') IS NOT NULL")->fetchColumn());
        } finally {
            \EnrolmentSync\Database\Schema::create($this->pdo);
        }
    }

    public function testApplyWithoutTheTableExplainsHowToCreateIt(): void
    {
        $this->pdo->exec('DROP TABLE enrolments');

        try {
            $this->expectException(\EnrolmentSync\Import\ImportException::class);
            $this->expectExceptionMessage('create-schema');
            $this->import([[]]);
        } finally {
            \EnrolmentSync\Database\Schema::create($this->pdo);
        }
    }
}
