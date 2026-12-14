<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\CliRunner;
use EnrolmentSync\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('slow')]
final class LargeFileTest extends DatabaseTestCase
{
    public function testTwoHundredThousandRowsImportWithinTheDefaultMemoryLimitAndAreIdempotent(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'large');
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/generate_large_csv.php') . ' ' . escapeshellarg($file) . ' 200000');
            $env = self::dbEnv() + ['LOG_FILE' => '/dev/null'];

            $dry = CliRunner::run(['import', '--file', $file, '--dry-run', '--format=json'], $env, ['-d', 'memory_limit=128M']);
            self::assertSame(0, $dry['exit'], $dry['stderr']);
            self::assertSame(0, $this->rowCount());

            $first = CliRunner::run(['import', '--file', $file], $env, ['-d', 'memory_limit=128M']);
            self::assertSame(0, $first['exit'], $first['stderr']);
            self::assertStringContainsString('Applied: 200000 create, 0 update, 0 unchanged', $first['stdout']);
            self::assertSame(200000, $this->rowCount());

            $second = CliRunner::run(['import', '--file', $file], $env, ['-d', 'memory_limit=128M']);
            self::assertSame(0, $second['exit'], $second['stderr']);
            self::assertStringContainsString('Applied: 0 create, 0 update, 200000 unchanged', $second['stdout']);
        } finally {
            @unlink($file);
        }
    }
}
