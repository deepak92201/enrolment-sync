<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain;

final readonly class RowResult
{
    /**
     * @param array<string, string> $raw
     * @param list<string> $changed
     */
    public function __construct(
        public int $line,
        public Action $action,
        public Reason $reason,
        public array $raw,
        public ?Enrolment $enrolment = null,
        public array $changed = [],
        public string $detail = '',
    ) {
    }

    /**
     * @param list<string> $changed
     */
    public function with(Action $action, Reason $reason, array $changed = [], string $detail = ''): self
    {
        return new self($this->line, $action, $reason, $this->raw, $this->enrolment, $changed, $detail);
    }
}
