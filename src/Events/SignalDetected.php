<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy\Events;

use Chkltlabs\Decoy\Signal;

final readonly class SignalDetected
{
    public function __construct(public Signal $signal) {}
}
