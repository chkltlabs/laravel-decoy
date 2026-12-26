<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

interface SignalStore
{
    public function record(string $subject, string $category): bool;

    public function remaining(string $subject): int;

    public function release(string $subject): void;
}
