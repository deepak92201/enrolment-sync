<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\CliRunner;
use EnrolmentSync\Tests\DatabaseTestCase;

final class ConcurrencyTest extends DatabaseTestCase
{
    public function testSimultaneousImportsOfOverlappingFilesLeaveConsistentData(): void
    {
        $keys = 1500;
        $variants = [
            ['status' => 'active', 'source_updated_at' => '2026-02-01T08:00:00'],
            ['status' => 'suspended', 'source_updated_at' => '2026-02-03T08:00:00'],
            ['status' => 'active', 'source_updated_at' => '2026-02-02T08:00:00'],
        ];

        $files = [];
        foreach ($variants as $variant) {
            $rows = [];
            for ($i = 1; $i <= $keys; $i++) {
                $rows[] = ['email' => "u{$i}@example.com"] + $variant;
            }
            $files[] = $this->csvFile($rows);
        }
        $reverse = [];
        for ($i = $keys; $i >= 1; $i--) {
            $reverse[] = ['email' => "u{$i}@example.com"] + $variants[1];
        }
        $files[] = $this->csvFile($reverse);

        $running = [];
        foreach (array_merge($files, $files) as $file) {
            $running[] = CliRunner::start(['import', '--file', $file, '--format=json'], self::dbEnv() + ['LOG_FILE' => '/dev/null']);
        }
        foreach ($running as $started) {
            $result = CliRunner::finish($started);
            self::assertSame(0, $result['exit'], $result['stderr']);
        }

        self::assertSame($keys, $this->rowCount());
        $distinct = $this->pdo->query(
            "SELECT count(DISTINCT (status, source_updated_at)) AS combos, min(status) AS status,
                    to_char(min(source_updated_at) AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS') AS source
             FROM enrolments"
        )->fetch();
        self::assertSame(1, (int) $distinct['combos']);
        self::assertSame('suspended', $distinct['status']);
        self::assertSame('2026-02-02T19:00:00', $distinct['source']);
    }

    public function testConcurrentImportsOfTheSameFileCreateEachEnrolmentOnce(): void
    {
        $rows = [];
        for ($i = 1; $i <= 30000; $i++) {
            $rows[] = ['email' => "u{$i}@example.com"];
        }
        $file = $this->csvFile($rows);

        $running = [];
        for ($i = 0; $i < 6; $i++) {
            $running[] = CliRunner::start(['import', '--file', $file], self::dbEnv() + ['LOG_FILE' => '/dev/null']);
        }
        $created = 0;
        foreach ($running as $started) {
            $result = CliRunner::finish($started);
            self::assertSame(0, $result['exit'], $result['stderr']);
            if (preg_match('/Applied: (\d+) create/', $result['stdout'], $m) === 1) {
                $created += (int) $m[1];
            }
        }

        self::assertSame(30000, $this->rowCount());
        self::assertSame(30000, $created);
    }
}
