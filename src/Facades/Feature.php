<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Facades;

use AsimCreative\FeatureFlags\FeatureManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static bool active(string $name, mixed $user = null)
 * @method static bool inactive(string $name, mixed $user = null)
 * @method static bool allActive(array $names, mixed $user = null)
 * @method static bool someActive(array $names, mixed $user = null)
 * @method static mixed when(string $name, \Closure $whenActive, ?\Closure $whenInactive = null, mixed $user = null)
 * @method static \AsimCreative\FeatureFlags\Flag enable(string $name)
 * @method static \AsimCreative\FeatureFlags\Flag disable(string $name)
 * @method static \AsimCreative\FeatureFlags\Flag enableForEveryone(string $name)
 * @method static \AsimCreative\FeatureFlags\Flag rollout(string $name, int $percentage)
 * @method static \AsimCreative\FeatureFlags\Flag enableFor(string $name, mixed ...$users)
 * @method static \AsimCreative\FeatureFlags\Flag disableFor(string $name, mixed ...$users)
 * @method static \AsimCreative\FeatureFlags\Flag environments(string $name, array|string $environments)
 * @method static \AsimCreative\FeatureFlags\Flag describe(string $name, ?string $description)
 * @method static void forget(string $name)
 * @method static \AsimCreative\FeatureFlags\Flag|null find(string $name)
 * @method static bool exists(string $name)
 * @method static array<string, \AsimCreative\FeatureFlags\Flag> all()
 * @method static int|null bucket(string $name, mixed $user)
 * @method static void flushCache()
 * @method static bool usesDatabase()
 *
 * @see FeatureManager
 */
class Feature extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FeatureManager::class;
    }
}
