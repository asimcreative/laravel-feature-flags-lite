<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Tests\Feature;

use AsimCreative\FeatureFlags\Tests\TestCase;
use Feature;
use Illuminate\Support\Facades\Artisan;

class CommandsTest extends TestCase
{
    public function test_feature_on_for_everyone(): void
    {
        $this->artisan('feature:on', ['name' => 'reports'])
            ->expectsOutputToContain('Feature [reports] is on for everyone.')
            ->assertSuccessful();

        $this->assertTrue(Feature::active('reports'));
    }

    public function test_feature_on_with_percentage_users_and_env(): void
    {
        $this->artisan('feature:on', [
            'name' => 'new-checkout',
            '--percentage' => '25',
            '--user' => ['7', 'qa@example.com'],
            '--environment' => ['production'],
            '--description' => 'One-page checkout',
        ])->expectsOutputToContain('25% of users, 2 listed users, in production')->assertSuccessful();

        $flag = Feature::find('new-checkout');
        $this->assertSame(25, $flag->percentage);
        $this->assertSame(['7', 'qa@example.com'], $flag->users);
        $this->assertSame(['production'], $flag->environments);
        $this->assertSame('One-page checkout', $flag->description);
        $this->assertTrue(Feature::active('new-checkout', 7));
    }

    public function test_feature_on_everyone_clears_rules(): void
    {
        Feature::rollout('search', 10);

        $this->artisan('feature:on', ['name' => 'search', '--everyone' => true])->assertSuccessful();

        $this->assertSame('on', Feature::find('search')->status());
    }

    public function test_feature_on_rejects_a_bad_percentage(): void
    {
        $this->artisan('feature:on', ['name' => 'a', '--percentage' => 'lots'])
            ->expectsOutputToContain('must be a whole number')
            ->assertFailed();

        $this->artisan('feature:on', ['name' => 'a', '--percentage' => '120'])
            ->expectsOutputToContain('from 0 to 100')
            ->assertFailed();

        $this->artisan('feature:on', ['name' => 'a', '--percentage' => '12.5'])
            ->expectsOutputToContain('whole number')
            ->assertFailed();

        $this->assertNull(Feature::find('a'), 'A rejected percentage must not create the flag.');
    }

    public function test_a_bad_percentage_does_not_switch_a_disabled_flag_on(): void
    {
        Feature::disable('payments');

        foreach (['lots', '120', '-5', '12.5'] as $percentage) {
            $this->artisan('feature:on', ['name' => 'payments', '--percentage' => $percentage])->assertFailed();
        }

        $this->assertFalse(Feature::find('payments')->enabled);
        $this->assertFalse(Feature::active('payments'));
    }

    public function test_an_empty_user_option_does_not_switch_the_flag_on(): void
    {
        $this->artisan('feature:on', ['name' => 'beta', '--user' => ['']])
            ->expectsOutputToContain('The --user option needs a user id or email.')
            ->assertFailed();

        $this->assertNull(Feature::find('beta'));
    }

    public function test_feature_off(): void
    {
        Feature::enable('reports');

        $this->artisan('feature:off', ['name' => 'reports'])
            ->expectsOutputToContain('off for everyone')
            ->assertSuccessful();

        $this->assertFalse(Feature::active('reports'));
    }

    public function test_feature_off_for_users(): void
    {
        Feature::enableFor('beta', 1, 2);

        $this->artisan('feature:off', ['name' => 'beta', '--user' => ['1']])->assertSuccessful();

        $this->assertSame(['2'], Feature::find('beta')->users);
        $this->assertTrue(Feature::find('beta')->enabled);
    }

    public function test_feature_off_forget(): void
    {
        $this->configure(['flags' => ['dark-mode' => true]])->disable('dark-mode');

        $this->artisan('feature:off', ['name' => 'dark-mode', '--forget' => true])->assertSuccessful();

        $this->assertDatabaseMissing('feature_flags', ['name' => 'dark-mode']);
        $this->assertTrue(Feature::active('dark-mode'));
    }

    public function test_feature_list_table(): void
    {
        $this->configure(['flags' => [
            'dark-mode' => true,
            'debug-bar' => ['environments' => ['local'], 'description' => 'Debug toolbar'],
        ]]);
        Feature::rollout('new-checkout', 25);

        $this->artisan('feature:list')
            ->expectsTable(
                ['Name', 'Status', 'Percentage', 'Users', 'Environments', 'Source', 'Description'],
                [
                    ['dark-mode', 'on', '-', '-', 'all', 'config', ''],
                    ['debug-bar', 'partial', '-', '-', 'local', 'config', 'Debug toolbar'],
                    ['new-checkout', 'partial', '25%', '-', 'all', 'database', ''],
                ],
            )
            ->assertSuccessful();
    }

    public function test_feature_list_json(): void
    {
        $this->configure(['flags' => ['dark-mode' => true]]);

        // Read the whole output at once: on Laravel 12 one written line can
        // only satisfy one expectsOutputToContain() call.
        $this->assertSame(0, Artisan::call('feature:list', ['--json' => true]));

        $output = Artisan::output();
        $flags = json_decode($output, true);

        $this->assertStringContainsString('"dark-mode": {', $output);
        $this->assertSame('on', $flags['dark-mode']['status']);
    }

    public function test_feature_list_when_empty(): void
    {
        $this->artisan('feature:list')->expectsOutputToContain('No feature flags yet')->assertSuccessful();
    }

    public function test_config_and_migration_are_publishable(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'feature-flags-config', '--force' => true])->assertSuccessful();
        $this->assertFileExists(config_path('feature-flags.php'));
        @unlink(config_path('feature-flags.php'));

        $this->artisan('vendor:publish', ['--tag' => 'feature-flags-migrations', '--force' => true])->assertSuccessful();
        $published = glob(database_path('migrations/*_create_feature_flags_table.php')) ?: [];
        $this->assertNotEmpty($published);
        array_map('unlink', $published);
    }
}
