<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit;

use EnrolmentSync\Domain\Enrolment;
use EnrolmentSync\Domain\Reason;
use EnrolmentSync\Import\Normalizer;
use EnrolmentSync\Import\Rejection;
use EnrolmentSync\Import\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private static function row(array $overrides = []): array
    {
        return $overrides + [
            'email' => 'a@example.com',
            'first_name' => 'ada',
            'last_name' => 'LOVELACE',
            'course_code' => ' cs101 ',
            'role' => 'Student',
            'starts_at' => '2026-03-01T09:00:00',
            'ends_at' => '2026-11-01T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-02-01T08:00:00',
        ];
    }

    private function validate(array $row): Enrolment|Rejection
    {
        return (new Validator(new Normalizer()))->validate($row);
    }

    public function testValidRowIsNormalised(): void
    {
        $result = $this->validate(self::row(['email' => ' A@Example.COM ']));

        self::assertInstanceOf(Enrolment::class, $result);
        self::assertSame('a@example.com', $result->email);
        self::assertSame('Ada', $result->firstName);
        self::assertSame('Lovelace', $result->lastName);
        self::assertSame('CS101', $result->courseCode);
        self::assertSame('student', $result->role);
    }

    /**
     * @return array<string, array{array<string, string>, Reason}>
     */
    public static function invalidRows(): array
    {
        return [
            'invalid email' => [['email' => 'john@example.com@example.com'], Reason::InvalidEmail],
            'empty last name' => [['last_name' => '  '], Reason::MissingField],
            'empty course' => [['course_code' => ''], Reason::MissingField],
            'unknown role' => [['role' => 'professor'], Reason::MissingField],
            'unknown status' => [['status' => 'deleted'], Reason::MissingField],
            'bad starts_at' => [['starts_at' => '2026-02-30T09:00:00'], Reason::BadDate],
            'bad ends_at' => [['ends_at' => 'later'], Reason::BadDate],
            'bad source_updated_at' => [['source_updated_at' => '2026-13-01T00:00:00'], Reason::BadDate],
            'ends before start' => [['starts_at' => '2026-05-01T09:00:00', 'ends_at' => '2026-04-01T09:00:00'], Reason::EndsBeforeStart],
            'invalid utf-8 name' => [['first_name' => "Ad\xC3\x28"], Reason::MissingField],
        ];
    }

    /**
     * @param array<string, string> $overrides
     */
    #[DataProvider('invalidRows')]
    public function testInvalidRowsAreRejectedWithTheRightReason(array $overrides, Reason $reason): void
    {
        $result = $this->validate(self::row($overrides));

        self::assertInstanceOf(Rejection::class, $result);
        self::assertSame($reason, $result->reason);
    }

    public function testEndsAtEqualToStartsAtIsAllowed(): void
    {
        $result = $this->validate(self::row(['ends_at' => '2026-03-01T09:00:00']));

        self::assertInstanceOf(Enrolment::class, $result);
    }

    public function testMissingFieldWinsOverOtherProblems(): void
    {
        $result = $this->validate(self::row(['email' => 'bad', 'last_name' => '']));

        self::assertInstanceOf(Rejection::class, $result);
        self::assertSame(Reason::MissingField, $result->reason);
    }
}
