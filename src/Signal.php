<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

use InvalidArgumentException;

/** Only developer-defined labels belong here. No user input or request objects. */
final readonly class Signal
{
    public function __construct(public string $detector, public string $category, public string $surface, public bool $confirmed = false, public bool $test = false, public ?string $version = null)
    {
        foreach ([$detector, $category, $surface] as $label) {
            if (! preg_match('/\A[a-z][a-z0-9_.-]{0,47}\z/', $label)) {
                throw new InvalidArgumentException('Invalid signal label.');
            }
        }
        if ($version !== null && ! preg_match('/\A[a-f0-9]{12}\z/', $version)) {
            throw new InvalidArgumentException('Invalid version.');
        }
    }
}
