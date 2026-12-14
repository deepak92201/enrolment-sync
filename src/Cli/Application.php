<?php

declare(strict_types=1);

namespace EnrolmentSync\Cli;

use EnrolmentSync\Database\Connection;
use EnrolmentSync\Database\Schema;
use EnrolmentSync\Domain\RowResult;
use EnrolmentSync\Import\ImportException;
use EnrolmentSync\Import\ImportLogger;
use EnrolmentSync\Import\ImportService;
use PDOException;

final class Application
{
    private const USAGE = <<<'TXT'
Usage:
  php bin/sync import --file <csv> [--dry-run] [--format=json|text]
  php bin/sync create-schema
TXT;

    /**
     * @param array<string, string> $env
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(private readonly array $env, private $stdout, private $stderr)
    {
    }

    /**
     * @param list<string> $argv arguments after the script name
     */
    public function run(array $argv): int
    {
        $command = $argv[0] ?? null;

        try {
            return match ($command) {
                'create-schema' => $this->createSchema(array_slice($argv, 1)),
                'import' => $this->import(array_slice($argv, 1)),
                null, '--help', '-h', 'help' => $this->usage(null, $command === null ? 2 : 0),
                default => $this->usage("Unknown command '{$command}'", 2),
            };
        } catch (UsageError $e) {
            return $this->usage($e->getMessage(), 2);
        } catch (ImportException $e) {
            fwrite($this->stderr, 'Error: ' . $e->getMessage() . "\n");

            return 1;
        } catch (PDOException $e) {
            fwrite($this->stderr, 'Database error: ' . $e->getMessage() . "\n");

            return 1;
        }
    }

    /**
     * @param list<string> $args
     */
    private function createSchema(array $args): int
    {
        if ($args !== []) {
            throw new UsageError('create-schema takes no arguments');
        }
        Schema::create(Connection::create($this->env));
        fwrite($this->stdout, "Schema ready.\n");

        return 0;
    }

    /**
     * @param list<string> $args
     */
    private function import(array $args): int
    {
        $file = null;
        $dryRun = false;
        $format = 'text';
        for ($i = 0; $i < count($args); $i++) {
            $arg = $args[$i];
            if ($arg === '--dry-run') {
                $dryRun = true;
            } elseif ($arg === '--file') {
                $file = $args[++$i] ?? throw new UsageError('--file needs a value');
            } elseif (str_starts_with($arg, '--file=')) {
                $file = substr($arg, 7);
            } elseif (str_starts_with($arg, '--format=')) {
                $format = substr($arg, 9);
            } elseif ($arg === '--format') {
                $format = $args[++$i] ?? throw new UsageError('--format needs a value');
            } else {
                throw new UsageError("Unknown option '{$arg}'");
            }
        }
        if ($file === null || $file === '') {
            throw new UsageError('--file is required');
        }
        if (!in_array($format, ['json', 'text'], true)) {
            throw new UsageError("--format must be json or text, got '{$format}'");
        }

        $service = new ImportService(
            Connection::create($this->env),
            new ImportLogger($this->env['LOG_FILE'] ?? 'php://stderr'),
            (int) ($this->env['IMPORT_LOCK_TIMEOUT_MS'] ?? 300000),
        );

        $json = $format === 'json';
        if ($dryRun) {
            $first = true;
            $this->start($json);
            foreach ($service->preview($file) as $row) {
                $this->emit($row, $json, $first);
                $first = false;
            }
            $this->finish($json);

            return 0;
        }

        $buffer = fopen('php://temp/maxmemory:1048576', 'w+b');
        $first = true;
        $out = $this->stdout;
        $this->stdout = $buffer;
        $this->start($json);
        try {
            $summary = $service->apply($file, function (RowResult $row) use ($json, &$first): void {
                $this->emit($row, $json, $first);
                $first = false;
            });
        } finally {
            $this->stdout = $out;
        }
        $this->finish($json, $buffer);
        rewind($buffer);
        stream_copy_to_stream($buffer, $this->stdout);
        fclose($buffer);

        if (!$json) {
            $counts = $summary->toArray()['actions'];
            fwrite($this->stdout, 'Applied: ' . implode(', ', array_map(
                static fn (string $action, int $n): string => "{$n} {$action}",
                array_keys($counts),
                $counts
            )) . "\n");
        }

        return 0;
    }

    private function start(bool $json): void
    {
        if ($json) {
            fwrite($this->stdout, '{"rows":[');
        }
    }

    /**
     * @param resource|null $stream
     */
    private function finish(bool $json, $stream = null): void
    {
        if ($json) {
            fwrite($stream ?? $this->stdout, "]}\n");
        }
    }

    private function emit(RowResult $row, bool $json, bool $first): void
    {
        if ($json) {
            fwrite($this->stdout, ($first ? '' : ',') . json_encode([
                'line' => $row->line,
                'action' => $row->action->value,
                'reason' => $row->reason->value,
            ]));

            return;
        }
        $line = sprintf('row %d: %s (%s)', $row->line, $row->action->value, $row->reason->value);
        if ($row->changed !== []) {
            $line .= ' changes: ' . implode(', ', $row->changed);
        }
        if ($row->detail !== '') {
            $line .= ' - ' . $row->detail;
        }
        fwrite($this->stdout, $line . "\n");
    }

    private function usage(?string $problem, int $code): int
    {
        $stream = $code === 0 ? $this->stdout : $this->stderr;
        fwrite($stream, ($problem !== null ? "Error: {$problem}\n\n" : '') . self::USAGE . "\n");

        return $code;
    }
}
