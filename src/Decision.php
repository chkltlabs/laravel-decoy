<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

final readonly class Decision
{
    public function __construct(public Signal $signal, public string $action, public ?string $subject = null, public int $seconds = 0) {}

    public function severity(): string
    {
        return $this->signal->confirmed ? 'high' : ($this->action === 'throttle' ? 'medium' : 'low');
    }
}
