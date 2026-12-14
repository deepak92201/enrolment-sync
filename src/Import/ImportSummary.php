<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use EnrolmentSync\Domain\Action;
use EnrolmentSync\Domain\RowResult;

final class ImportSummary
{
    /** @var array<string, int> */
    private array $actions;

    /** @var array<string, int> */
    private array $reasons = [];

    public function __construct()
    {
        $this->actions = array_fill_keys(array_column(Action::cases(), 'value'), 0);
    }

    public function add(RowResult $row): void
    {
        $this->actions[$row->action->value]++;
        $this->reasons[$row->reason->value] = ($this->reasons[$row->reason->value] ?? 0) + 1;
    }

    /**
     * @return array{total: int, actions: array<string, int>, reasons: array<string, int>}
     */
    public function toArray(): array
    {
        return ['total' => array_sum($this->actions), 'actions' => $this->actions, 'reasons' => $this->reasons];
    }
}
