<?php

namespace Teksite\IconLaravel\Tests\Unit;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Teksite\IconLaravel\Service\IconManager;
use Teksite\IconLaravel\Support\CacheManager;
use Teksite\IconLaravel\Tests\TestCase;

/**
 * Cache entries are versioned per type and file (path, mtime, size), so a changed
 * file is never served from a stale entry, and a failed load is never cached.
 */
class IconManagerCachingTest extends TestCase
{
    public function test_with_caching_disabled_nothing_is_written_to_the_cache(): void
    {
        Config::set('icon-setting.cache.enabled', false);

        $manager = new IconManager();
        $manager->hasIcon('arrow-down');

        $this->assertNull(Cache::get(CacheManager::cacheKey()));
    }

    public function test_with_caching_disabled_a_changed_file_is_picked_up_by_a_new_instance(): void
    {
        Config::set('icon-setting.cache.enabled', false);

        $file = $this->putJsonFixture('outline.json', ['v1' => "<path d='M1,1'/>"]);
        Config::set('icon-setting.path.outline', $file);

        $this->assertTrue((new IconManager())->hasIcon('v1'));

        File::put($file, json_encode(['v2' => "<path d='M2,2'/>"]));

        $second = new IconManager();
        $this->assertTrue($second->hasIcon('v2'));
        $this->assertFalse($second->hasIcon('v1'));
    }

    public function test_with_caching_enabled_the_set_is_stored_once_and_served_from_the_cache(): void
    {
        Config::set('icon-setting.cache.enabled', true);

        $file = $this->putJsonFixture('outline.json', ['v1' => "<path d='M1,1'/>"]);
        Config::set('icon-setting.path.outline', $file);

        $this->assertTrue((new IconManager())->hasIcon('v1'));

        $index = Cache::get(CacheManager::cacheKey());

        $this->assertIsArray($index);
        $this->assertCount(1, $index);
        $this->assertSame(['v1' => "<path d='M1,1'/>"], Cache::get($index[0]));

        $this->assertTrue((new IconManager())->hasIcon('v1'));
        $this->assertCount(1, Cache::get(CacheManager::cacheKey()));
    }

    public function test_with_caching_enabled_a_changed_file_gets_a_new_versioned_entry(): void
    {
        Config::set('icon-setting.cache.enabled', true);

        $file = $this->putJsonFixture('outline.json', ['v1' => "<path d='M1,1'/>"]);
        Config::set('icon-setting.path.outline', $file);

        $this->assertTrue((new IconManager())->hasIcon('v1'));

        // A different size changes the version even when the modification time does not move.
        File::put($file, json_encode(['v2' => "<path d='M2,2'/>", 'v3' => "<path d='M3,3'/>"]));
        clearstatcache(true, $file);

        $second = new IconManager();

        $this->assertTrue($second->hasIcon('v2'));
        $this->assertFalse($second->hasIcon('v1'));
    }

    public function test_a_failed_load_is_never_cached(): void
    {
        Log::spy();
        Config::set('icon-setting.cache.enabled', true);
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', '{ not json'));

        $this->assertSame([], (new IconManager())->getIconNames('outline'));
        $this->assertNull(Cache::get(CacheManager::cacheKey()));
    }

    public function test_clear_cache_removes_every_entry_and_flushes_the_live_manager(): void
    {
        Config::set('icon-setting.cache.enabled', true);

        $file = $this->putJsonFixture('outline.json', ['v1' => "<path d='M1,1'/>"]);
        Config::set('icon-setting.path.outline', $file);

        $manager = $this->app->make(IconManager::class);
        $this->assertTrue($manager->hasIcon('v1'));

        $index = Cache::get(CacheManager::cacheKey());

        File::put($file, json_encode(['v2' => "<path d='M2,2'/>", 'v3' => "<path d='M3,3'/>"]));
        CacheManager::clearCache();

        $this->assertNull(Cache::get(CacheManager::cacheKey()));
        $this->assertNull(Cache::get($index[0]));
        $this->assertTrue($manager->hasIcon('v2'), 'the shared manager must not keep serving the old set');
    }
}
