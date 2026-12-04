<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Facades\Cache;

class SafeCache
{
    /**
     * Remember a value using cache tags when supported (Redis/Array),
     * falling back cleanly to standard cache on database/file stores (e.g. Render Free Tier).
     *
     * @param  list<string>  $tags
     */
    public static function remember(array $tags, string $key, int $ttlSeconds, Closure $callback): mixed
    {
        if (Cache::getStore() instanceof TaggableStore) {
            return Cache::tags($tags)->remember($key, $ttlSeconds, $callback);
        }

        return Cache::remember($key, $ttlSeconds, $callback);
    }

    /**
     * Flush tagged entries when supported, or clear cache safely otherwise.
     *
     * @param  list<string>  $tags
     */
    public static function flush(array $tags): void
    {
        try {
            if (Cache::getStore() instanceof TaggableStore) {
                Cache::tags($tags)->flush();

                return;
            }

            Cache::flush();
        } catch (\Throwable) {
            // Never crash model persistence if cache store is temporarily unavailable
        }
    }
}
