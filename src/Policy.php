<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

interface Policy
{
    public function decide(Signal $signal, ?string $subject, string $mode): Decision;
}
