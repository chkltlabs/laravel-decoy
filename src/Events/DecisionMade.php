<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy\Events;

use Chkltlabs\Decoy\Decision;

final readonly class DecisionMade
{
    public function __construct(public Decision $decision) {}
}
