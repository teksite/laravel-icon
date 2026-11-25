<?php

namespace Teksite\IconLaravel\Support;

use Illuminate\Support\Facades\Cache;
use Teksite\IconLaravel\Service\IconManager;


/**
 * Cache helpers for icon sets. Holds no state: everything lives in the cache store and in config.
 *
 * Every cached set has its own key below the configured base key. The base key itself stores
 * the list of those keys so that clearCache() can remove them without cache tags.
 */
class CacheManager
{

    /**
     * Upper bound for remembered keys; the oldest are forgotten first.
     */
    private const MAX_INDEXED_KEYS = 50;

    public static function isCacheEnabled(): bool
    {
        return (bool)self::getSetting('enabled', false);
    }

    public static function cacheKey(): string
    {
        return (string)self::getSetting('key', 'svg_icons.icons');
    }

    public static function getCacheTTL(): int
    {
        return (int)self::getSetting('ttl', 2592000);
    }

    /**
     * Get a cached icon set, or null on a miss.
     *
     * @return array<string, string>|null
     */
    public static function getSet(string $key): ?array
    {
        $value = Cache::get($key);

        return is_array($value) ? $value : null;
    }

    /**
     * Store an icon set and remember its key for clearCache().
     *
     * @param array<string, string> $set
     */
    public static function putSet(string $key, array $set): void
    {
        $ttl = self::getCacheTTL();

        Cache::put($key, $set, $ttl);

        $index = self::index();

        if (in_array($key, $index, true)) return;

        $index[] = $key;

        while (count($index) > self::MAX_INDEXED_KEYS) {
            Cache::forget((string)array_shift($index));
        }

        Cache::put(self::cacheKey(), $index, $ttl);
    }


    private static function getSetting(string $key, mixed $default): mixed
    {
        $config = config('icon-setting.cache', []);

        return is_array($config) && isset($config[$key]) ? $config[$key] : $default;
    }

    /**
     * Remove every cached icon set and reset the live manager of this process.
     */
    public static function clearCache(): void
    {
        foreach (self::index() as $key) {
            Cache::forget($key);
        }

        Cache::forget(self::cacheKey());

        if (app()->resolved(IconManager::class)) {
            app(IconManager::class)->flush();
        }
    }


    /**
     * @return array<int, string>
     */
    private static function index(): array
    {
        $stored = Cache::get(self::cacheKey());

        if (!is_array($stored)) return [];

        // Only keys below the base key count; this also ignores data stored by older versions.
        $prefix = self::cacheKey().'.';

        return array_values(array_filter(
            $stored,
            static fn(mixed $key): bool => is_string($key) && str_starts_with($key, $prefix)
        ));
    }
}
