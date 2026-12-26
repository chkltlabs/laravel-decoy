<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy\Integrations;

use Chkltlabs\Decoy\Detector;
use Chkltlabs\Decoy\Signal;
use Spatie\Honeypot\Exceptions\SpamException;
use Spatie\Honeypot\SpamProtection;

final class SpatieForm implements Detector
{
    public function __construct(private string $surface) {}

    public function detect(#[\SensitiveParameter] mixed $input): ?Signal
    {
        $checker = app(SpamProtection::class);
        if (! is_array($input) || array_filter($input, fn (mixed $item): bool => ! is_string($item) && $item !== null)) {
            return new Signal('spatie', 'form', $this->surface);
        }
        try {
            $checker->check($input);
        } catch (SpamException) {
            return new Signal('spatie', 'form', $this->surface);
        }

        return null;
    }
}
