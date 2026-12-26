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
        try {
            app(SpamProtection::class)->check($input);
        } catch (SpamException|\TypeError) {
            return new Signal('spatie', 'form', $this->surface);
        }

        return null;
    }
}
