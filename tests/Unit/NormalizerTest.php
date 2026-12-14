<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit;

use EnrolmentSync\Import\Normalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NormalizerTest extends TestCase
{
    private Normalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new Normalizer();
    }

    public function testEmailIsTrimmedAndLowercased(): void
    {
        self::assertSame('user15@example.com', $this->normalizer->email("  USER15@Example.COM \t"));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'lowercase' => ['linh nakamura', 'Linh Nakamura'],
            'uppercase' => ['JANE DOE', 'Jane Doe'],
            'apostrophe' => ["o'brien", "O'Brien"],
            'hyphen' => ['SMITH-JONES', 'Smith-Jones'],
            'inner whitespace' => ["  Mary \t  Ann  ", 'Mary Ann'],
            'mixed case is kept' => ['McDonald', 'McDonald'],
            'unicode' => ['ÉLODIE', 'Élodie'],
        ];
    }

    #[DataProvider('names')]
    public function testNamesAreNormalised(string $input, string $expected): void
    {
        self::assertSame($expected, $this->normalizer->name($input));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function emails(): array
    {
        return [
            'plain' => ['user@example.com', true],
            'plus tag' => ['user+tag@example.co.nz', true],
            'double at' => ['john@example.com@example.com', false],
            'no domain dot' => ['user@localhost', false],
            'no local part' => ['@example.com', false],
            'space inside' => ['us er@example.com', false],
            'consecutive dots' => ['a..b@example.com', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('emails')]
    public function testEmailValidity(string $email, bool $valid): void
    {
        self::assertSame($valid, $this->normalizer->isValidEmail($email));
    }

    public function testLocalWinterTimeConvertsToUtc(): void
    {
        self::assertSame(gmdate('U', strtotime('2026-06-14 21:00:00 UTC')), (string) $this->normalizer->timestamp('2026-06-15T09:00:00'));
    }

    public function testLocalSummerTimeUsesDaylightSavingOffset(): void
    {
        self::assertSame((string) strtotime('2026-01-14 20:00:00 UTC'), (string) $this->normalizer->timestamp('2026-01-15T09:00:00'));
    }

    public function testExplicitOffsetIsHonoured(): void
    {
        self::assertSame((string) strtotime('2026-01-15 09:00:00 UTC'), (string) $this->normalizer->timestamp('2026-01-15T09:00:00Z'));
        self::assertSame((string) strtotime('2026-01-15 07:00:00 UTC'), (string) $this->normalizer->timestamp('2026-01-15T09:00:00+02:00'));
    }

    public function testSecondsAreOptional(): void
    {
        self::assertSame($this->normalizer->timestamp('2026-03-11T09:00:00'), $this->normalizer->timestamp('2026-03-11T09:00'));
    }

    public function testNonExistentLocalTimeInSpringForwardGapIsRejected(): void
    {
        self::assertNull($this->normalizer->timestamp('2026-09-27T02:30:00'));
    }

    public function testAmbiguousLocalTimeInAutumnOverlapUsesFirstOccurrence(): void
    {
        self::assertSame((string) strtotime('2027-04-03 13:30:00 UTC'), (string) $this->normalizer->timestamp('2027-04-04T02:30:00'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badTimestamps(): array
    {
        return [
            'impossible date' => ['2026-02-30T09:00:00'],
            'month 13' => ['2026-13-01T09:00:00'],
            'hour 24' => ['2026-03-01T24:00:00'],
            'garbage' => ['tomorrow'],
            'date only' => ['2026-03-01'],
            'slashes' => ['01/03/2026 09:00'],
        ];
    }

    #[DataProvider('badTimestamps')]
    public function testBadTimestampsAreRejected(string $value): void
    {
        self::assertNull($this->normalizer->timestamp($value));
    }
}
