<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use EnrolmentSync\Database\EnrolmentRepository;
use EnrolmentSync\Domain\Action;
use EnrolmentSync\Domain\Enrolment;
use EnrolmentSync\Domain\Reason;
use EnrolmentSync\Domain\RowResult;
use Generator;
use PDO;
use PDOException;
use Throwable;

final class ImportService
{
    private const CHUNK_SIZE = 1000;

    private CsvReader $reader;
    private Validator $validator;
    private EnrolmentRepository $repository;
    private DiffEngine $diff;

    public function __construct(
        private readonly PDO $pdo,
        private readonly ?ImportLogger $logger = null,
        private readonly int $lockTimeoutMs = 300000,
    ) {
        $this->reader = new CsvReader();
        $this->validator = new Validator(new Normalizer());
        $this->repository = new EnrolmentRepository($this->pdo);
        $this->diff = new DiffEngine($this->repository);
    }

    /**
     * @return Generator<int, RowResult>
     */
    public function preview(string $path): Generator
    {
        $summary = new ImportSummary();
        $started = microtime(true);
        $this->logger?->log('import_started', ['mode' => 'dry-run', 'file' => basename($path)]);

        foreach ($this->classify($path) as $row) {
            $summary->add($row);
            yield $row;
        }

        $this->logFinished('dry-run', $path, $summary, $started);
    }

    /**
     * @param callable(RowResult): void|null $onRow
     */
    public function apply(string $path, ?callable $onRow = null): ImportSummary
    {
        $summary = new ImportSummary();
        $started = microtime(true);
        $this->logger?->log('import_started', ['mode' => 'apply', 'file' => basename($path)]);

        try {
            if (!$this->repository->schemaExists()) {
                throw new ImportException('The enrolments table does not exist. Run "php bin/sync create-schema" first.');
            }
            $this->pdo->beginTransaction();
            $this->repository->lockImports($this->lockTimeoutMs);

            $pending = [];
            foreach ($this->classify($path) as $row) {
                $summary->add($row);
                if ($row->enrolment !== null && ($row->action === Action::Create || $row->action === Action::Update)) {
                    $pending[] = $row->enrolment;
                    if (count($pending) >= self::CHUNK_SIZE) {
                        $this->repository->upsert($pending);
                        $pending = [];
                    }
                }
                if ($onRow !== null) {
                    $onRow($row);
                }
            }
            $this->repository->upsert($pending);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->logger?->log('import_failed', ['mode' => 'apply', 'file' => basename($path), 'error' => $e->getMessage()]);
            throw $e instanceof PDOException ? $this->databaseError($e) : $e;
        }

        $this->logFinished('apply', $path, $summary, $started);

        return $summary;
    }

    /**
     * @return Generator<int, RowResult>
     */
    private function classify(string $path): Generator
    {
        $detector = new DuplicateDetector();
        foreach ($this->reader->read($path) as $raw) {
            $validated = $this->validator->validate($raw);
            if ($validated instanceof Enrolment) {
                $detector->observe($validated);
            }
        }

        $chunk = [];
        foreach ($this->reader->read($path) as $line => $raw) {
            $validated = $this->validator->validate($raw);
            if ($validated instanceof Rejection) {
                $chunk[] = new RowResult($line, Action::Skip, $validated->reason, $raw, null, [], $validated->detail);
            } else {
                $verdict = $detector->check($validated);
                $chunk[] = $verdict === null
                    ? new RowResult($line, Action::Create, Reason::Ok, $raw, $validated)
                    : new RowResult($line, $verdict[0], $verdict[1], $raw, $validated, [], self::detail($verdict[1]));
            }

            if (count($chunk) >= self::CHUNK_SIZE) {
                foreach ($this->diff->classify($chunk) as $row) {
                    yield $row;
                }
                $chunk = [];
            }
        }
        foreach ($this->diff->classify($chunk) as $row) {
            yield $row;
        }
    }

    private static function detail(Reason $reason): string
    {
        return match ($reason) {
            Reason::RoleConflictInFile => 'same email and course appear in the file with different roles',
            Reason::DuplicateInFile => 'same email, course and role as an earlier row in the file',
            Reason::StaleSource => 'older source_updated_at than an earlier row for the same enrolment',
            default => '',
        };
    }

    private function databaseError(PDOException $e): ImportException
    {
        if ($e->getCode() === '55P03') {
            return new ImportException('Another import is still running; gave up waiting for it to finish. Nothing was changed.', 0, $e);
        }

        return new ImportException('Database error, nothing was changed: ' . $e->getMessage(), 0, $e);
    }

    private function logFinished(string $mode, string $path, ImportSummary $summary, float $started): void
    {
        $this->logger?->log('import_finished', [
            'mode' => $mode,
            'file' => basename($path),
            'summary' => $summary->toArray(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'peak_memory_bytes' => memory_get_peak_usage(true),
        ]);
    }
}
