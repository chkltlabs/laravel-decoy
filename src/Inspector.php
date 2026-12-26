<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

interface Inspector
{
    public function matches(Marker $marker, string $text): bool;
}
