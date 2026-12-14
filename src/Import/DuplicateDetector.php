<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use EnrolmentSync\Domain\Action;
use EnrolmentSync\Domain\Enrolment;
use EnrolmentSync\Domain\Reason;

final class DuplicateDetector
{
    /** @var array<string, int> */
    private array $rolesByPerson = [];

    /** @var array<string, int> */
    private array $firstSourceByIdentity = [];

    public function observe(Enrolment $enrolment): void
    {
        $person = self::hash($enrolment->email . "\0" . $enrolment->courseCode);
        $this->rolesByPerson[$person] = ($this->rolesByPerson[$person] ?? 0) | self::roleBit($enrolment->role);
    }

    /**
     * @return array{Action, Reason}|null
     */
    public function check(Enrolment $enrolment): ?array
    {
        $person = self::hash($enrolment->email . "\0" . $enrolment->courseCode);
        $roles = $this->rolesByPerson[$person] ?? 0;
        if ($roles & ($roles - 1)) {
            return [Action::Conflict, Reason::RoleConflictInFile];
        }

        $identity = self::hash($enrolment->email . "\0" . $enrolment->courseCode . "\0" . $enrolment->role);
        if (!isset($this->firstSourceByIdentity[$identity])) {
            $this->firstSourceByIdentity[$identity] = $enrolment->sourceUpdatedAt;

            return null;
        }

        return [
            Action::Skip,
            $enrolment->sourceUpdatedAt < $this->firstSourceByIdentity[$identity]
                ? Reason::StaleSource
                : Reason::DuplicateInFile,
        ];
    }

    private static function roleBit(string $role): int
    {
        return 1 << array_search($role, Enrolment::ROLES, true);
    }

    private static function hash(string $value): string
    {
        return hash('xxh128', $value, true);
    }
}
