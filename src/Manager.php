<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

use Illuminate\Support\Facades\Cache;

final class Manager
{
    /** @var array<string,Detector> */
    private array $detectors = [];

    public function __construct(private Inspector $inspector, private Policy $policy, private SignalStore $store) {}

    public function register(string $name, Detector $detector): void
    {
        new Signal($name, 'registration', 'registry');
        $this->detectors[$name] = $detector;
        event(new Events\CanaryRegistered($name));
    }

    public function detectors(): array
    {
        return array_keys($this->detectors);
    }

    public function detect(string $name, #[\SensitiveParameter] mixed $input, #[\SensitiveParameter] ?string $session = null): ?Decision
    {
        if (config('decoy.mode') === 'disabled') {
            return null;
        }
        $detector = $this->detectors[$name] ?? throw new \InvalidArgumentException('Unknown detector.');
        $signal = $detector->detect($input);

        return $signal ? $this->report($signal, $session) : null;
    }

    public function issue(string $name): Marker
    {
        new Signal($name, 'marker', 'registry');

        return new Marker($name, 'dc_'.bin2hex(random_bytes(24)), now()->timestamp + (int) config('decoy.ttl'));
    }

    public function inspect(#[\SensitiveParameter] Marker $marker, #[\SensitiveParameter] string $text): bool
    {
        if ($marker->expiresAt <= now()->timestamp) {
            throw new \RuntimeException('Expired inspection marker.');
        }

        return $this->inspector->matches($marker, $text);
    }

    public function subject(#[\SensitiveParameter] string $session): string
    {
        $key = config('decoy.key') ?: config('app.key');
        if (! $key || $session === '') {
            throw new \LogicException('Configure a key and a session identifier.');
        }

        return hash_hmac('sha256', 'decoy:'.$session, $key);
    }

    public function evaluate(Signal $signal, #[\SensitiveParameter] ?string $session = null): Decision
    {
        $mode = config('decoy.mode');
        if ($mode !== 'disabled' && ! Configuration::valid()) {
            return new Decision($signal, 'degraded');
        }

        return $this->policy->decide($signal, $session === null || $mode === 'disabled' ? null : $this->subject($session), $mode);
    }

    public function report(Signal $signal, #[\SensitiveParameter] ?string $session = null): Decision
    {
        $decision = $this->evaluate($signal, $session);
        if (config('decoy.mode') === 'disabled') {
            return $decision;
        }
        event(new Events\SignalDetected($signal));
        if ($signal->confirmed) {
            event(new Events\CanaryTriggered($signal));
        }
        event(new Events\DecisionMade($decision));
        if (! $signal->test) {
            try {
                $key = 'decoy:metrics:'.now()->format('Ymd').':'.$decision->severity();
                $cache = Cache::store(config('decoy.store'));
                $cache->add($key, 0, 172800);
                $cache->increment($key);
            } catch (\Throwable) {/* Counters cannot override a decision. */
            }
        }

        return $decision;
    }

    public function remaining(#[\SensitiveParameter] string $session): int
    {
        if (config('decoy.mode') !== 'enforce' || ! Configuration::valid()) {
            return 0;
        }
        try {
            return $this->store->remaining($this->subject($session));
        } catch (\Throwable) {
            return 0;
        }
    }

    public function release(string $subject): void
    {
        $this->store->release($subject);
    }

    public function verify(): bool
    {
        try {
            $marker = $this->issue('verification');
            $passed = $this->inspect($marker, $marker->value()) && ! $this->inspect($marker, 'ordinary text');
        } catch (\Throwable) {
            $passed = false;
        }
        event(new Events\VerificationFinished($passed));

        return $passed;
    }

    public function rotate(string $name): void
    {
        new Signal($name, 'rotation', 'registry');
        $version = bin2hex(random_bytes(6));
        if (! Cache::store(config('decoy.store'))->forever('decoy:version:'.$name, $version)) {
            throw new \RuntimeException('Rotation failed.');
        }
        event(new Events\CanaryRotated($name, $version));
    }

    public function identifier(string $name): string
    {
        new Signal($name, 'rotation', 'registry');

        return $this->subject($name.':'.Cache::store(config('decoy.store'))->get('decoy:version:'.$name, 'initial'));
    }
}
