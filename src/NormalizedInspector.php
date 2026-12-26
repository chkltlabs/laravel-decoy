<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

final class NormalizedInspector implements Inspector
{
    public function matches(#[\SensitiveParameter] Marker $marker, #[\SensitiveParameter] string $text): bool
    {
        $normalized = preg_replace('/[\s\p{Cf}]+/u', '', $text);
        if ($normalized === null) {
            throw new \UnexpectedValueException('Invalid response encoding.');
        }

        return stripos($normalized, $marker->value()) !== false;
    }
}
