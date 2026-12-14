<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\CliRunner;
use EnrolmentSync\Tests\DatabaseTestCase;

final class CliTest extends DatabaseTestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logFile = tempnam(sys_get_temp_dir(), 'log');
    }

    protected function tearDown(): void
    {
        @unlink($this->logFile);
        parent::tearDown();
    }

    /**
     * @param list<string> $args
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function cli(array $args): array
    {
        return CliRunner::run($args, self::dbEnv() + ['LOG_FILE' => $this->logFile]);
    }

    public function testDryRunJsonHasExactlyTheDocumentedShape(): void
    {
        $file = $this->csvFile([[]]);

        $result = $this->cli(['import', '--file', $file, '--dry-run', '--format=json']);

        self::assertSame(0, $result['exit']);
        self::assertSame('{"rows":[{"line":1,"action":"create","reason":"ok"}]}' . "\n", $result['stdout']);
    }

    public function testDryRunJsonOfEmptyDataIsStillValidJson(): void
    {
        $file = $this->csvFile([]);

        $result = $this->cli(['import', '--file=' . $file, '--dry-run', '--format=json']);

        self::assertSame('{"rows":[]}' . "\n", $result['stdout']);
    }

    public function testDryRunLeavesTheDatabaseUntouched(): void
    {
        $this->cli(['import', '--file', $this->csvFile([[]]), '--dry-run']);

        self::assertSame(0, $this->rowCount());
    }

    public function testRealImportWritesRowsAndReportsThem(): void
    {
        $file = $this->csvFile([[], ['email' => 'bad']]);

        $result = $this->cli(['import', '--file', $file, '--format=json']);

        self::assertSame(0, $result['exit']);
        self::assertSame(
            ['rows' => [['line' => 1, 'action' => 'create', 'reason' => 'ok'], ['line' => 2, 'action' => 'skip', 'reason' => 'invalid_email']]],
            json_decode($result['stdout'], true)
        );
        self::assertSame(1, $this->rowCount());
    }

    public function testTextFormatNamesRowsActionsAndReasons(): void
    {
        $result = $this->cli(['import', '--file', $this->csvFile([['email' => 'bad']]), '--dry-run', '--format=text']);

        self::assertStringContainsString('row 1: skip (invalid_email)', $result['stdout']);
    }

    public function testCreateSchemaIsRepeatable(): void
    {
        self::assertSame(0, $this->cli(['create-schema'])['exit']);
        self::assertSame(0, $this->cli(['create-schema'])['exit']);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function badInvocations(): array
    {
        return [
            'no command' => [[]],
            'unknown command' => [['frobnicate']],
            'missing --file' => [['import', '--dry-run']],
            'unknown option' => [['import', '--file', 'x.csv', '--bogus']],
            'bad format' => [['import', '--file', 'x.csv', '--format=xml']],
            '--file without value' => [['import', '--file']],
            'schema with arguments' => [['create-schema', 'now']],
        ];
    }

    /**
     * @param list<string> $args
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badInvocations')]
    public function testInvalidArgumentsExitWithUsageErrorAndHelp(array $args): void
    {
        $result = $this->cli($args);

        self::assertSame(2, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertStringContainsString('Usage:', $result['stderr']);
    }

    public function testMissingFileExitsWithAnActionableMessage(): void
    {
        $result = $this->cli(['import', '--file', '/nonexistent.csv', '--dry-run']);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('File not found: /nonexistent.csv', $result['stderr']);
    }

    public function testMalformedHeaderExitsWithoutAStackTrace(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($file, "foo,bar\n1,2\n");

        $result = $this->cli(['import', '--file', $file, '--dry-run']);
        unlink($file);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('missing required column', $result['stderr']);
        self::assertStringNotContainsString('Stack trace', $result['stderr']);
    }

    public function testUnreachableDatabaseExitsWithAnActionableMessage(): void
    {
        $result = CliRunner::run(
            ['import', '--file', $this->csvFile([[]]), '--dry-run'],
            ['DB_PORT' => '1'] + self::dbEnv() + ['LOG_FILE' => $this->logFile]
        );

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Cannot connect to PostgreSQL', $result['stderr']);
    }

    public function testEveryImportLogEntryIsJsonWithABatchOrigin(): void
    {
        $this->cli(['import', '--file', $this->csvFile([[]])]);

        $entries = array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($this->logFile, FILE_IGNORE_NEW_LINES)
        );
        self::assertNotEmpty($entries);
        foreach ($entries as $entry) {
            self::assertSame('0ba22bdb', $entry['batch_origin']);
        }
    }
}
