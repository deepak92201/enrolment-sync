<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain;

final readonly class Enrolment
{
    public const ROLES = ['student', 'teacher', 'assistant'];
    public const STATUSES = ['active', 'suspended'];

    public function __construct(
        public string $email,
        public string $firstName,
        public string $lastName,
        public string $courseCode,
        public string $role,
        public int $startsAt,
        public int $endsAt,
        public string $status,
        public int $sourceUpdatedAt,
    ) {
    }
}
