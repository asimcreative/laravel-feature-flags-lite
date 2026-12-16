<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Tests;

use AsimCreative\FeatureFlags\FeatureFlagsServiceProvider;
use AsimCreative\FeatureFlags\FeatureManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [FeatureFlagsServiceProvider::class];
    }

    /**
     * @param  Application  $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return ['Feature' => \AsimCreative\FeatureFlags\Facades\Feature::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.env', 'production');
        $app['config']->set('auth.providers.users.model', Fixtures\User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        $migration = require __DIR__.'/../database/migrations/create_feature_flags_table.php';
        $migration->up();

        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
        });

        $this->beforeApplicationDestroyed(static function () use ($migration): void {
            $migration->down();
            Schema::dropIfExists('users');
        });
    }

    protected function features(): FeatureManager
    {
        return $this->app->make(FeatureManager::class);
    }

    /**
     * Apply config changes and get a fresh manager that reads them.
     *
     * @param  array<string, mixed>  $config
     */
    protected function configure(array $config): FeatureManager
    {
        foreach ($config as $key => $value) {
            $this->app['config']->set("feature-flags.{$key}", $value);
        }

        $this->app->forgetScopedInstances();

        return $this->features();
    }

    protected function user(string $email = 'ali@example.com'): Fixtures\User
    {
        return Fixtures\User::create(['name' => strtok($email, '@'), 'email' => $email]);
    }
}
