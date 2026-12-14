<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use EnrolmentSync\Domain\Enrolment;
use EnrolmentSync\Domain\Reason;

final class Validator
{
    public function __construct(private readonly Normalizer $normalizer)
    {
    }

    /**
     * @param array<string, string> $raw
     */
    public function validate(array $raw): Enrolment|Rejection
    {
        foreach (CsvReader::REQUIRED_COLUMNS as $column) {
            $value = trim($raw[$column] ?? '');
            if ($value === '') {
                return new Rejection(Reason::MissingField, "{$column} is empty");
            }
            if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                return new Rejection(Reason::MissingField, "{$column} is not valid UTF-8 text");
            }
        }

        $email = $this->normalizer->email($raw['email']);
        if (!$this->normalizer->isValidEmail($email)) {
            return new Rejection(Reason::InvalidEmail, "'{$email}' is not a valid email address");
        }

        $role = mb_strtolower(trim($raw['role']));
        if (!in_array($role, Enrolment::ROLES, true)) {
            return new Rejection(Reason::MissingField, "role '{$role}' must be one of " . implode(', ', Enrolment::ROLES));
        }
        $status = mb_strtolower(trim($raw['status']));
        if (!in_array($status, Enrolment::STATUSES, true)) {
            return new Rejection(Reason::MissingField, "status '{$status}' must be one of " . implode(', ', Enrolment::STATUSES));
        }

        $times = [];
        foreach (['starts_at', 'ends_at', 'source_updated_at'] as $column) {
            $parsed = $this->normalizer->timestamp($raw[$column]);
            if ($parsed === null) {
                return new Rejection(Reason::BadDate, "{$column} '" . trim($raw[$column]) . "' is not a valid local timestamp");
            }
            $times[$column] = $parsed;
        }
        if ($times['ends_at'] < $times['starts_at']) {
            return new Rejection(Reason::EndsBeforeStart, 'ends_at is before starts_at');
        }

        return new Enrolment(
            $email,
            $this->normalizer->name($raw['first_name']),
            $this->normalizer->name($raw['last_name']),
            $this->normalizer->courseCode($raw['course_code']),
            $role,
            $times['starts_at'],
            $times['ends_at'],
            $status,
            $times['source_updated_at'],
        );
    }
}
