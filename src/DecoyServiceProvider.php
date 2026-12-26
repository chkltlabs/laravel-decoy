<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

final class DecoyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/decoy.php', 'decoy');
        foreach ([Inspector::class => NormalizedInspector::class, Policy::class => DefaultPolicy::class, SignalStore::class => CacheStore::class] as $contract => $implementation) {
            $this->app->bindIf($contract, $implementation);
        }
        $this->app->singleton(Manager::class, static function ($app): Manager {
            $store = $app->make(SignalStore::class);
            // A stateful extension must see the same history during evaluation and release.
            $app->instance(SignalStore::class, $store);

            return new Manager($app->make(Inspector::class), $app->make(Policy::class), $store);
        });
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }
        $this->publishes([__DIR__.'/../config/decoy.php' => config_path('decoy.php')], 'decoy-config');
        Artisan::command('decoy:list', function (Manager $manager): void {
            $this->line(implode(', ', $manager->detectors()) ?: 'No custom detectors');
        })->purpose('List registered detectors');
        Artisan::command('decoy:status', function (): int {
            $mode = config('decoy.mode');
            $ok = Configuration::ready();
            if ($ok && config('cache.stores.'.(config('decoy.store') ?: config('cache.default')).'.driver') === 'array') {
                $this->warn('Array cache is process-local. Do not rely on it across requests.');
            }
            $this->line($ok ? "Ready ($mode)" : 'Check configuration or cache');

            return $ok ? 0 : 1;
        })->purpose('Check configuration and cache');
        Artisan::command('decoy:verify', function (Manager $manager): int {
            $ok = $manager->verify();
            $this->line($ok ? 'Inspection passed' : 'Inspection failed');

            return $ok ? 0 : 1;
        })->purpose('Check clean and marked responses');
        Artisan::command('decoy:test', function (Manager $manager): void {
            $this->line($manager->report(new Signal('self-test', 'synthetic', 'console', true, true))->action);
        })->purpose('Dispatch a synthetic event');
        Artisan::command('decoy:rotate {name}', function (Manager $manager): void {
            $manager->rotate($this->argument('name'));
            $this->info('Identifier rotated');
        })->purpose('Rotate a named synthetic identifier');
        Artisan::command('decoy:prune', function (): void {
            event(new Events\PruneRequested);
            $this->info('Pruning requested. Cache counters expire automatically.');
        })->purpose('Run application retention listeners');
        Artisan::command('decoy:metrics', function (): void {
            foreach (['high', 'medium', 'low'] as $level) {
                $this->line($level.' '.Cache::store(config('decoy.store'))->get('decoy:metrics:'.now()->format('Ymd').':'.$level, 0));
            }
        })->purpose('Show approximate daily counts');
    }
}
