<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

use Illuminate\Support\Facades\Cache;

final class Configuration
{
    public static function valid(): bool
    {
        if (! in_array(config('decoy.mode'), ['disabled', 'observe', 'protect', 'enforce'], true)) {
            return false;
        }
        foreach (['threshold', 'categories', 'ttl', 'cooldown', 'window'] as $key) {
            $value = config('decoy.'.$key);
            if (! is_int($value) || $value < 1) {
                return false;
            }
        }

        return config('decoy.threshold') <= 128 && config('decoy.categories') <= 128;
    }

    public static function ready(): bool
    {
        try {
            if (! self::valid() || ! (config('decoy.key') ?: config('app.key'))) {
                return false;
            }
            $cache = Cache::store(config('decoy.store'));
            $key = 'decoy:check:'.bin2hex(random_bytes(8));

            return $cache->lock($key.':lock', 5)->block(1, fn (): bool => $cache->put($key, 1, 10) && $cache->pull($key) == 1);
        } catch (\Throwable) {
            return false;
        }
    }
}
