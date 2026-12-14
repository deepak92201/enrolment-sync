<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use EnrolmentSync\Database\EnrolmentRepository;
use EnrolmentSync\Domain\Action;
use EnrolmentSync\Domain\Enrolment;
use EnrolmentSync\Domain\Reason;
use EnrolmentSync\Domain\RowResult;

final class DiffEngine
{
    public function __construct(private readonly EnrolmentRepository $repository)
    {
    }

    /**
     * @param list<RowResult> $rows rows still to be compared with the database carry an enrolment and Action::Create
     * @return list<RowResult>
     */
    public function classify(array $rows): array
    {
        $pendingIndexes = [];
        foreach ($rows as $i => $row) {
            if ($row->enrolment !== null && $row->action === Action::Create) {
                $pendingIndexes[] = $i;
            }
        }
        $enrolments = array_map(static fn (int $i): Enrolment => $rows[$i]->enrolment, $pendingIndexes);
        $stored = $this->repository->findStored($enrolments);

        foreach ($pendingIndexes as $i) {
            $incoming = $rows[$i]->enrolment;
            $existing = $stored[EnrolmentRepository::key($incoming->email, $incoming->courseCode, $incoming->role)] ?? null;
            $rows[$i] = $existing === null
                ? $rows[$i]->with(Action::Create, Reason::Ok)
                : $this->compare($rows[$i], $incoming, $existing);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $existing
     */
    private function compare(RowResult $row, Enrolment $incoming, array $existing): RowResult
    {
        if ($incoming->sourceUpdatedAt < (int) $existing['source_updated_at']) {
            return $row->with(Action::Skip, Reason::StaleSource);
        }

        $changed = [];
        $fields = [
            'first_name' => $incoming->firstName,
            'last_name' => $incoming->lastName,
            'starts_at' => $incoming->startsAt,
            'ends_at' => $incoming->endsAt,
            'status' => $incoming->status,
            'source_updated_at' => $incoming->sourceUpdatedAt,
        ];
        foreach ($fields as $column => $value) {
            if ($value !== (is_int($value) ? (int) $existing[$column] : $existing[$column])) {
                $changed[] = $column;
            }
        }

        return $changed === []
            ? $row->with(Action::Unchanged, Reason::Ok)
            : $row->with(Action::Update, Reason::Ok, $changed);
    }
}
