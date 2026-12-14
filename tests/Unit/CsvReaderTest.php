<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit;

use EnrolmentSync\Import\CsvReader;
use EnrolmentSync\Import\ImportException;
use PHPUnit\Framework\TestCase;

final class CsvReaderTest extends TestCase
{
    private const HEADER = 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at';

    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'csv');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    /**
     * @return list<array<string, string>>
     */
    private function read(string $content): array
    {
        file_put_contents($this->path, $content);

        return iterator_to_array((new CsvReader())->read($this->path), false);
    }

    public function testRowsAreKeyedByDataRowNumberStartingAtOne(): void
    {
        file_put_contents($this->path, self::HEADER . "\na@x.com,A,B,C1,student,s,e,active,u\nb@x.com,A,B,C1,student,s,e,active,u\n");
        $lines = array_keys(iterator_to_array((new CsvReader())->read($this->path)));

        self::assertSame([1, 2], $lines);
    }

    public function testExtraColumnsAreIgnoredAndCrLfAndBomAreHandled(): void
    {
        $rows = $this->read("\xEF\xBB\xBF" . self::HEADER . ",notes\r\na@x.com,A,B,C1,student,s,e,active,u,hello\r\n");

        self::assertSame('a@x.com', $rows[0]['email']);
        self::assertSame('hello', $rows[0]['notes']);
    }

    public function testBlankLinesAreSkippedWithoutConsumingARowNumber(): void
    {
        file_put_contents($this->path, self::HEADER . "\na@x.com,A,B,C1,student,s,e,active,u\n\nb@x.com,A,B,C1,student,s,e,active,u\n");

        self::assertSame([1, 2], array_keys(iterator_to_array((new CsvReader())->read($this->path))));
    }

    public function testShortRowsAreFilledWithEmptyStrings(): void
    {
        $rows = $this->read(self::HEADER . "\na@x.com,A\n");

        self::assertSame('', $rows[0]['status']);
    }

    public function testQuotedFieldsMayContainCommasAndNewlines(): void
    {
        $rows = $this->read(self::HEADER . ",notes\na@x.com,A,B,C1,student,s,e,active,u,\"one, two\nthree\"\n");

        self::assertSame("one, two\nthree", $rows[0]['notes']);
    }

    public function testMissingFileIsReported(): void
    {
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('File not found');
        iterator_to_array((new CsvReader())->read('/nonexistent/file.csv'));
    }

    public function testEmptyFileIsReported(): void
    {
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('empty');
        $this->read('');
    }

    public function testMissingRequiredColumnIsReported(): void
    {
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('status');
        $this->read("email,first_name,last_name,course_code,role,starts_at,ends_at,source_updated_at\n");
    }

    public function testUnterminatedQuoteIsReportedAsMalformed(): void
    {
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('Malformed CSV');
        $this->read(self::HEADER . "\na@x.com,\"A," . str_repeat('x', 1100000) . "\n");
    }
}
