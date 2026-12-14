<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use DateTimeImmutable;
use DateTimeZone;

final class Normalizer
{
    private const TIMESTAMP = '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?(Z|[+-]\d{2}:?\d{2})?$/';

    private DateTimeZone $institution;
    private DateTimeZone $utc;

    public function __construct(string $institutionTimezone = 'Pacific/Auckland')
    {
        $this->institution = new DateTimeZone($institutionTimezone);
        $this->utc = new DateTimeZone('UTC');
    }

    public function email(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public function isValidEmail(string $email): bool
    {
        if ($email === '' || strlen($email) > 254 || substr_count($email, '@') !== 1) {
            return false;
        }
        [$local, $domain] = explode('@', $email);
        if ($local === '' || strlen($local) > 64 || preg_match('/\s/u', $email) === 1) {
            return false;
        }
        if (str_starts_with($local, '.') || str_ends_with($local, '.') || str_contains($local, '..')) {
            return false;
        }

        return preg_match('/^[^\s@.]+(\.[^\s@.]+)+$/u', $domain) === 1;
    }

    public function name(string $value): string
    {
        $collapsed = trim((string) preg_replace('/\s+/u', ' ', $value));
        if ($collapsed !== mb_strtolower($collapsed) && $collapsed !== mb_strtoupper($collapsed)) {
            return $collapsed;
        }

        return (string) preg_replace_callback(
            '/(^|[\s\-\'’])(\p{L})/u',
            static fn (array $m): string => $m[1] . mb_strtoupper($m[2]),
            mb_strtolower($collapsed)
        );
    }

    public function courseCode(string $value): string
    {
        return mb_strtoupper(trim($value));
    }

    public function timestamp(string $value): ?int
    {
        if (preg_match(self::TIMESTAMP, trim($value), $m) !== 1) {
            return null;
        }
        $seconds = ($m[6] ?? '') === '' ? 0 : (int) $m[6];
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[4] > 23 || (int) $m[5] > 59 || $seconds > 59) {
            return null;
        }
        $local = sprintf('%s-%s-%s %s:%s:%02d', $m[1], $m[2], $m[3], $m[4], $m[5], $seconds);
        $offset = $m[7] ?? '';

        if ($offset === '') {
            $parsed = new DateTimeImmutable($local, $this->institution);
            if ($parsed->format('Y-m-d H:i:s') !== $local) {
                return null;
            }
            $earliest = $parsed->getTimestamp();
            foreach ([-3600, 3600] as $shift) {
                $candidate = $parsed->setTimestamp($earliest + $shift);
                if ($candidate->format('Y-m-d H:i:s') === $local) {
                    $earliest = min($earliest, $earliest + $shift);
                }
            }

            return $earliest;
        }
        if ($offset === 'Z') {
            $offset = '+00:00';
        } elseif (strlen($offset) === 5) {
            $offset = substr($offset, 0, 3) . ':' . substr($offset, 3);
        }

        return (new DateTimeImmutable($local . $offset, $this->utc))->getTimestamp();
    }
}
