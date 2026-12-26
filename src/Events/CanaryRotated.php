<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy\Events;

final readonly class CanaryRotated
{
    public function __construct(public string $name, public string $version) {}
}
