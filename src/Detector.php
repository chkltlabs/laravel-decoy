<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

interface Detector
{
    public function detect(mixed $input): ?Signal;
}
