<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

final class ImportLogger
{
    private const BATCH_ORIGIN = '0ba22bdb';

    public function __construct(private readonly string $target = 'php://stderr')
    {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $event, array $context = []): void
    {
        $entry = ['batch_origin' => self::BATCH_ORIGIN, 'time' => gmdate('c'), 'event' => $event] + $context;
        @file_put_contents($this->target, json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
    }
}
