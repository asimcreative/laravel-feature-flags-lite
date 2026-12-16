<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags;

use AsimCreative\FeatureFlags\Http\Middleware\EnsureFeatureIsActive;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class FeatureFlagsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/feature-flags.php', 'feature-flags');

        // Scoped: Octane and queue workers start each request or job with fresh flags.
        $this->app->scoped(FeatureManager::class, static function (Application $app): FeatureManager {
            return new FeatureManager($app, (array) $app['config']->get('feature-flags', []));
        });

        $this->app->alias(FeatureManager::class, 'feature-flags');
    }

    public function boot(): void
    {
        $this->registerBladeDirectives();

        $this->app->make(Router::class)->aliasMiddleware('feature', EnsureFeatureIsActive::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\FeatureOnCommand::class,
                Console\FeatureOffCommand::class,
                Console\FeatureListCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/feature-flags.php' => $this->app->configPath('feature-flags.php'),
            ], 'feature-flags-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations/create_feature_flags_table.php' => $this->app->databasePath('migrations/'.date('Y_m_d_His').'_create_feature_flags_table.php'),
            ], 'feature-flags-migrations');
        }
    }

    protected function registerBladeDirectives(): void
    {
        // @feature('name') ... @elsefeature('other') ... @else ... @endfeature
        // @unlessfeature('name') ... @endfeature
        Blade::if('feature', function (string $name, mixed $user = null): bool {
            return $this->app->make(FeatureManager::class)->active($name, $user);
        });
    }
}
