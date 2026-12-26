<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy\Events;

final readonly class VerificationFinished
{
    public function __construct(public bool $passed) {}
}
