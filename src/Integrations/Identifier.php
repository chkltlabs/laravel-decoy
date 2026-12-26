<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy\Integrations;

use Chkltlabs\Decoy\Detector;
use Chkltlabs\Decoy\Signal;

final class Identifier implements Detector
{
    public function __construct(private string $name, private string $category, private string $surface, #[\SensitiveParameter] private string $expected) {}

    public function detect(#[\SensitiveParameter] mixed $input): ?Signal
    {
        if ($this->expected === '' || ! is_string($input) || ! hash_equals($this->expected, $input)) {
            return null;
        }

        return new Signal($this->name, $this->category, $this->surface, true);
    }
}
