<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

use Illuminate\Support\Facades\Cache;

final class CacheStore implements SignalStore
{
    public function record(string $subject, string $category): bool
    {
        $cache = Cache::store(config('decoy.store'));

        return $cache->lock('decoy:lock:'.$subject, 5)->block(1, function () use ($cache, $subject, $category): bool {
            $key = 'decoy:signals:'.$subject;
            $now = now()->timestamp;
            $window = (int) config('decoy.window');
            $hits = array_filter($cache->get($key, []), fn (array $item): bool => $item[0] > $now - $window);
            $hits[] = [$now, $category];
            $hits = array_slice($hits, -128);
            if (! $cache->put($key, $hits, $window)) {
                throw new \RuntimeException('Could not persist correlation history.');
            }
            $match = count($hits) >= config('decoy.threshold') && count(array_unique(array_column($hits, 1))) >= config('decoy.categories');
            if ($match && config('decoy.mode') === 'enforce') {
                $ttl = (int) config('decoy.cooldown');
                if (! $cache->put('decoy:until:'.$subject, $now + $ttl, $ttl)) {
                    throw new \RuntimeException('Could not persist cooldown.');
                }
                $cache->forget($key);
            }

            return $match;
        });
    }

    public function remaining(string $subject): int
    {
        return max(0, (int) Cache::store(config('decoy.store'))->get('decoy:until:'.$subject) - now()->timestamp);
    }

    public function release(string $subject): void
    {
        $cache = Cache::store(config('decoy.store'));
        $cache->lock('decoy:lock:'.$subject, 5)->block(1, function () use ($cache, $subject): void {
            foreach (['signals', 'until'] as $type) {
                $key = "decoy:$type:$subject";
                if (! $cache->forget($key) && $cache->has($key)) {
                    throw new \RuntimeException('Could not release session.');
                }
            }
        });
    }
}
