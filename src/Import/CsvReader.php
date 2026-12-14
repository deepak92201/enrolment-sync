<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use Generator;

final class CsvReader
{
    public const REQUIRED_COLUMNS = [
        'email',
        'first_name',
        'last_name',
        'course_code',
        'role',
        'starts_at',
        'ends_at',
        'status',
        'source_updated_at',
    ];

    private const MAX_RECORD_BYTES = 1048576;

    /**
     * @return Generator<int, array<string, string>> data row number (1-based, header excluded) => columns by name
     */
    public function read(string $path): Generator
    {
        if (!is_file($path)) {
            throw new ImportException("File not found: {$path}");
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new ImportException("File is not readable: {$path}");
        }

        try {
            $header = $this->readHeader($handle);
            $width = count($header);
            $line = 0;
            while (true) {
                $start = ftell($handle);
                $record = fgetcsv($handle, null, ',', '"', '');
                if ($record === false) {
                    break;
                }
                if ($record === [null]) {
                    continue;
                }
                $line++;
                if ((int) ftell($handle) - (int) $start > self::MAX_RECORD_BYTES) {
                    throw new ImportException("Malformed CSV at data row {$line}: record is larger than 1 MiB (unterminated quote?)");
                }
                $row = [];
                for ($i = 0; $i < $width; $i++) {
                    $row[$header[$i]] = (string) ($record[$i] ?? '');
                }
                yield $line => $row;
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     * @return list<string>
     */
    private function readHeader($handle): array
    {
        $record = fgetcsv($handle, 65536, ',', '"', '');
        if ($record === false || $record === [null]) {
            throw new ImportException('CSV file is empty: the header row is missing');
        }
        $record[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $record[0]);
        $header = array_map(static fn (?string $name): string => mb_strtolower(trim((string) $name)), $record);
        $missing = array_diff(self::REQUIRED_COLUMNS, $header);
        if ($missing !== []) {
            throw new ImportException('CSV header is missing required column(s): ' . implode(', ', $missing));
        }

        return $header;
    }
}
