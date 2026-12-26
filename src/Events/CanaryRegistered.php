<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy\Events;

final readonly class CanaryRegistered
{
    public function __construct(public string $name) {}
}
