<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

final class DefaultPolicy implements Policy
{
    public function __construct(private SignalStore $store) {}

    public function decide(Signal $signal, ?string $subject, string $mode): Decision
    {
        if ($mode === 'disabled' || $signal->test) {
            return new Decision($signal, 'ignore');
        }
        if ($signal->confirmed) {
            return new Decision($signal, $mode === 'observe' ? 'observe' : ($signal->category === 'disclosure' ? 'suppress' : 'alert'), $subject);
        }
        if ($subject !== null) {
            try {
                if ($this->store->record($subject, $signal->category)) {
                    return new Decision($signal, $mode === 'enforce' ? 'throttle' : 'would-throttle', $subject, (int) config('decoy.cooldown'));
                }
            } catch (\Throwable) {
                return new Decision($signal, 'degraded', $subject);
            }
        }

        return new Decision($signal, 'observe', $subject);
    }
}
