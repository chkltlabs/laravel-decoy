<?php

namespace Chkltlabs\Decoy\Tests;

use Chkltlabs\Decoy\Decoy;
use Chkltlabs\Decoy\DecoyServiceProvider;
use Chkltlabs\Decoy\Events;
use Chkltlabs\Decoy\Integrations\Identifier;
use Chkltlabs\Decoy\Signal;
use Illuminate\Support\Facades\Event;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class DecoyTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [DecoyServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['decoy.key' => 'only-for-test', 'cache.default' => 'array']);
    }

    #[Test]
    public function marker_is_unique_short_lived_and_absent_from_events(): void
    {
        $a = Decoy::issue('fit');
        $b = Decoy::issue('fit');
        $this->assertFalse(Decoy::inspect($a, $b->value()));
        $this->assertTrue(Decoy::inspect($a, chunk_split(strtoupper($a->value()), 6)));
        $this->assertStringNotContainsString($a->value(), json_encode($a));
        config(['decoy.mode' => 'protect']);
        Event::fake();
        $decision = Decoy::report(new Signal('fit', 'disclosure', 'public', true, false, $a->version), 'private-session');
        $this->assertSame('suppress', $decision->action);
        $this->assertSame('high', $decision->severity());
        Event::assertDispatched(Events\CanaryTriggered::class);
        Event::assertDispatched(Events\DecisionMade::class, fn ($e) => ! str_contains(serialize($e), $a->value()) && ! str_contains(serialize($e), 'private-session'));
        $this->travel(6)->minutes();
        $this->expectException(\RuntimeException::class);
        Decoy::inspect($a, 'test');
    }

    #[Test]
    public function enforcement_requires_multiple_categories_and_expires(): void
    {
        config(['decoy.mode' => 'enforce']);
        $a = new Signal('contact', 'form', 'contact');
        $b = new Signal('page', 'resource', 'web');
        foreach (range(1, 3) as $i) {
            $this->assertSame('observe', Decoy::report($a, 'a')->action);
        }
        $this->assertSame('observe', Decoy::report($b, 'b')->action);
        $this->assertSame('throttle', Decoy::report($b, 'a')->action);
        $this->assertGreaterThan(0, Decoy::remaining('a'));
        $this->assertSame(0, Decoy::remaining('b'));
        $this->travel(16)->minutes();
        $this->assertSame(0, Decoy::remaining('a'));
        foreach ([$a, $a, $b] as $signal) {
            $decision = Decoy::report($signal, 'a');
        }
        Decoy::release($decision->subject);
        $this->assertSame(0, Decoy::remaining('a'));
    }

    #[Test]
    public function observation_simulates_without_restriction(): void
    {
        foreach (['a', 'a', 'b'] as $category) {
            $decision = Decoy::report(new Signal('detector', $category, 'web'), 'same');
        }
        $this->assertSame('would-throttle', $decision->action);
        $this->assertSame(0, Decoy::remaining('same'));
    }

    #[Test]
    public function registered_identifier_detects_only_exact_matches(): void
    {
        Decoy::register('admin', new Identifier('login', 'identity', 'admin', 'synthetic'));
        $this->assertNull(Decoy::detect('admin', 'unrelated'));
        $this->assertSame('observe', Decoy::detect('admin', 'synthetic')->action);
        config(['decoy.mode' => 'disabled']);
        Event::fake();
        $this->assertNull(Decoy::detect('admin', 'synthetic'));
        $this->assertSame('ignore', Decoy::report(new Signal('a', 'b', 'c'), 'session')->action);
        Event::assertNothingDispatched();
    }

    #[Test]
    public function failures_do_not_create_restrictions(): void
    {
        config(['decoy.mode' => 'enforce', 'decoy.store' => 'missing']);
        $this->assertSame('degraded', Decoy::report(new Signal('test', 'form', 'web'), 'session')->action);
        $this->assertSame(0, Decoy::remaining('session'));
    }

    #[Test]
    public function commands_exclude_synthetic_metrics_and_rotate_identifiers(): void
    {
        $before = Decoy::identifier('private');
        foreach (['list', 'status', 'verify', 'test', 'prune', 'rotate private'] as $cmd) {
            $this->artisan("decoy:$cmd")->assertSuccessful();
        }
        $this->assertNotSame($before, Decoy::identifier('private'));
        $this->artisan('decoy:metrics')->expectsOutput('high 0')->assertSuccessful();
    }

    #[Test]
    public function rejects_request_data_as_a_label(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Signal('some@example.com','form','contact');
    }
}
