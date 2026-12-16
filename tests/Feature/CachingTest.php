<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Tests\Feature;

use AsimCreative\FeatureFlags\FeatureFlag;
use AsimCreative\FeatureFlags\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CachingTest extends TestCase
{
    public function test_flags_load_with_one_query_and_are_cached(): void
    {
        FeatureFlag::create(['name' => 'a', 'enabled' => true]);
        FeatureFlag::create(['name' => 'b', 'enabled' => false]);

        DB::enableQueryLog();

        $features = $this->configure([]);
        $features->active('a');
        $features->active('b');
        $features->active('c');

        $this->assertCount(1, DB::getQueryLog());
        $this->assertTrue(Cache::has('feature-flags'));

        // A fresh manager (next request) reads the cache, not the database.
        DB::flushQueryLog();
        $this->configure([])->active('a');
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_writes_clear_the_cache(): void
    {
        $features = $this->configure([]);
        $features->enable('a');
        $features->active('a');

        $this->assertTrue(Cache::has('feature-flags'));

        $features->disable('a');

        $this->assertFalse(Cache::has('feature-flags'));
        $this->assertFalse($this->configure([])->active('a'));
    }

    public function test_direct_database_changes_show_after_flush(): void
    {
        $features = $this->configure([]);
        $features->enable('a');
        $this->assertTrue($features->active('a'));

        FeatureFlag::query()->where('name', 'a')->update(['enabled' => false]);
        $this->assertTrue($this->configure([])->active('a'), 'still cached');

        $features->flushCache();
        $this->assertFalse($this->configure([])->active('a'));
    }

    public function test_custom_cache_key_and_store(): void
    {
        $this->app['config']->set('cache.stores.flags', ['driver' => 'array']);

        $features = $this->configure(['cache' => ['enabled' => true, 'store' => 'flags', 'key' => 'my-flags', 'ttl' => 60]]);
        $features->enable('a');
        $features->active('a');

        $this->assertTrue(Cache::store('flags')->has('my-flags'));
        $this->assertFalse(Cache::store('array')->has('my-flags'));
    }

    public function test_cache_can_be_turned_off(): void
    {
        $features = $this->configure(['cache' => ['enabled' => false]]);
        $features->enable('a');

        DB::enableQueryLog();
        $this->configure(['cache' => ['enabled' => false]])->active('a');
        $this->configure(['cache' => ['enabled' => false]])->active('a');

        $this->assertCount(2, DB::getQueryLog());
        $this->assertFalse(Cache::has('feature-flags'));
    }

    public function test_cache_holds_plain_arrays(): void
    {
        $this->configure([])->rollout('a', 40);
        $this->configure([])->active('a');

        $this->assertSame(
            ['a' => ['enabled' => true, 'users' => [], 'percentage' => 40, 'environments' => [], 'description' => null]],
            Cache::get('feature-flags'),
        );
    }
}
