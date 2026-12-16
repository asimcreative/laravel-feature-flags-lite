<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Concerns;

use AsimCreative\FeatureFlags\FeatureManager;

/**
 * Add to your User model: $user->hasFeature('new-checkout').
 */
trait HasFeatures
{
    public function hasFeature(string $name): bool
    {
        return app(FeatureManager::class)->active($name, $this);
    }

    public function lacksFeature(string $name): bool
    {
        return ! $this->hasFeature($name);
    }
}
