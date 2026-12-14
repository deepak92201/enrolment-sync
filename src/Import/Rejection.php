<?php

declare(strict_types=1);

namespace EnrolmentSync\Import;

use EnrolmentSync\Domain\Reason;

final readonly class Rejection
{
    public function __construct(public Reason $reason, public string $detail)
    {
    }
}
