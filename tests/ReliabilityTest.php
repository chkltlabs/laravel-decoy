<?php

namespace Chkltlabs\Decoy\Tests;

use Chkltlabs\Decoy\Decoy;
use Chkltlabs\Decoy\DecoyServiceProvider;
use Chkltlabs\Decoy\Integrations\SpatieForm;
use Chkltlabs\Decoy\Manager;
use Chkltlabs\Decoy\Signal;
use Chkltlabs\Decoy\SignalStore;
use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Facade;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Honeypot\SpamProtection;

final class ReliabilityTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [DecoyServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['decoy.key' => 'local-test', 'cache.default' => 'array']);
    }

    #[Test]
    public function failed_cooldown_write_does_not_claim_to_throttle_or_erase_observations(): void
    {
        $store = new class extends ArrayStore
        {
            public function put($key, $value, $seconds)
            {
                return str_starts_with($key, 'decoy:until:') ? false : parent::put($key, $value, $seconds);
            }
        };
        Cache::extend('broken', fn () => Cache::repository($store));
        config(['cache.stores.broken' => ['driver' => 'broken'], 'decoy.store' => 'broken', 'decoy.mode' => 'enforce']);
        foreach (['a', 'a', 'b'] as $category) {
            $decision = Decoy::report(new Signal('form', $category, 'web'), 'same');
        }
        $this->assertSame('degraded', $decision->action);
        $this->assertSame(0, Decoy::remaining('same'));
        $this->assertCount(3, $store->get('decoy:signals:'.$decision->subject));
    }

    #[Test]
    public function status_requires_locks(): void
    {
        $store = new class extends ArrayStore
        {
            public function lock($name, $seconds = 0, $owner = null)
            {
                throw new \RuntimeException('unavailable');
            }
        };
        Cache::extend('broken', fn () => Cache::repository($store));
        config(['cache.stores.broken' => ['driver' => 'broken'], 'decoy.store' => 'broken']);
        $this->artisan('decoy:status')->assertFailed();
    }

    #[Test]
    public function invalid_options_cannot_activate_protection(): void
    {
        foreach ([['mode', 'observer'], ['window', 0], ['cooldown', -1], ['threshold', 129], ['categories', 0], ['ttl', 0]] as [$key,$value]) {
            $previous = config('decoy.'.$key);
            config(['decoy.'.$key => $value]);
            $this->assertSame('degraded', Decoy::report(new Signal('fit', 'disclosure', 'public', true))->action);
            $this->artisan('decoy:status')->assertFailed();
            config(['decoy.'.$key => $previous]);
        }
    }

    #[Test]
    public function session_and_input_are_redacted_in_exception_frames(): void
    {
        $prev = ini_set('zend.exception_ignore_args', '0');
        try {
            foreach ([Decoy::class, Manager::class] as $caller) {
                try {
                    if ($caller === Decoy::class) {
                        Decoy::detect('missing', 'sample-field', 'sample-session');
                    } else {
                        app(Manager::class)->detect('missing', 'sample-field', 'sample-session');
                    }
                    $this->fail('Expected a missing detector.');
                } catch (\InvalidArgumentException $e) {
                    foreach ($e->getTrace() as $frame) {
                        if (in_array($frame['class'] ?? null, [Decoy::class, Manager::class, Facade::class], true)) {
                            $this->assertStringNotContainsString('sample-', json_encode($frame['args'] ?? []));
                        }
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $prev);
        }
    }

    #[Test]
    public function identifiers_must_have_rotatable_names(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Decoy::identifier('invalid label');
    }

    #[Test]
    public function checker_faults_do_not_accuse_a_visitor(): void
    {
        $this->app->bind(SpamProtection::class, fn () => throw new \TypeError('dependency broken'));
        $this->expectException(\TypeError::class);
        (new SpatieForm('contact'))->detect([]);
    }

    #[Test]
    public function release_uses_the_same_lock_and_history_writes_must_succeed(): void
    {
        $store = new class extends ArrayStore
        {
            public array $lockNames = [];

            public function lock($name, $seconds = 0, $owner = null)
            {
                $this->lockNames[] = $name;

                return parent::lock($name, $seconds, $owner);
            }

            public function put($key, $value, $seconds)
            {
                return str_starts_with($key, 'decoy:signals:') ? false : parent::put($key, $value, $seconds);
            }
        };
        Cache::extend('failing', fn () => Cache::repository($store));
        config(['cache.stores.failing' => ['driver' => 'failing'], 'decoy.store' => 'failing']);
        $decision = Decoy::report(new Signal('form', 'category', 'web'), 'same');
        Decoy::release($decision->subject);
        $this->assertSame(['decoy:lock:'.$decision->subject, 'decoy:lock:'.$decision->subject], $store->lockNames);
        $this->assertSame('degraded', $decision->action);
    }

    #[Test]
    public function policy_uses_the_managers_store_instance(): void
    {
        config(['decoy.mode' => 'enforce']);
        $this->app->bind(SignalStore::class, fn () => new class implements SignalStore
        {
            private int $seconds = 0;

            public function record(string $subject, string $category): bool
            {
                $this->seconds = 900;

                return true;
            }

            public function remaining(string $subject): int
            {
                return $this->seconds;
            }

            public function release(string $subject): void
            {
                $this->seconds = 0;
            }
        });
        $decision = Decoy::report(new Signal('form', 'category', 'web'), 'example');
        $this->assertSame('throttle', $decision->action);
        $this->assertSame(900,Decoy::remaining('example'));
        Decoy::release($decision->subject);
        $this->assertSame(0,Decoy::remaining('example'));
    }
}
