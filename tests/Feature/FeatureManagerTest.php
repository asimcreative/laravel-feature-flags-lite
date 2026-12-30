<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Tests\Feature;

use AsimCreative\FeatureFlags\Exceptions\ReadOnlyFlags;
use AsimCreative\FeatureFlags\FeatureFlag;
use AsimCreative\FeatureFlags\Flag;
use AsimCreative\FeatureFlags\Tests\TestCase;
use Feature;

class FeatureManagerTest extends TestCase
{
    public function test_unknown_flags_use_the_default(): void
    {
        $this->assertFalse(Feature::active('missing'));
        $this->assertTrue(Feature::inactive('missing'));

        $this->assertTrue($this->configure(['default' => true])->active('missing'));
    }

    public function test_config_flags(): void
    {
        $features = $this->configure(['flags' => [
            'dark-mode' => true,
            'old-checkout' => false,
            'debug-bar' => ['environments' => ['local']],
        ]]);

        $this->assertTrue($features->active('dark-mode'));
        $this->assertFalse($features->active('old-checkout'));
        $this->assertFalse($features->active('debug-bar'));

        $this->app['config']->set('app.env', 'local');
        $this->assertTrue($features->active('debug-bar'));
    }

    public function test_signed_in_user_is_used_by_default(): void
    {
        $ali = $this->user('ali@example.com');
        $sara = $this->user('sara@example.com');

        $this->configure(['flags' => ['beta' => ['users' => [$ali->id]]]]);

        $this->assertFalse(Feature::active('beta'), 'guest');

        $this->actingAs($ali);
        $this->assertTrue(Feature::active('beta'));

        $this->actingAs($sara);
        $this->assertFalse(Feature::active('beta'));
    }

    public function test_users_can_be_listed_by_email(): void
    {
        $ali = $this->user('Ali@Example.com');

        $features = $this->configure(['flags' => ['beta' => ['users' => ['ali@example.com']]]]);

        $this->assertTrue($features->active('beta', $ali));
        $this->assertTrue($features->active('beta', 'ali@example.com'));
        $this->assertFalse($features->active('beta', 'sara@example.com'));
    }

    public function test_explicit_user_can_be_a_model_id_or_object_with_identifier(): void
    {
        $features = $this->configure(['flags' => ['beta' => ['users' => [42, 'team-7']]]]);

        $team = new class
        {
            public function featureFlagIdentifier(): string
            {
                return 'team-7';
            }
        };

        $this->assertTrue($features->active('beta', 42));
        $this->assertTrue($features->active('beta', '42'));
        $this->assertTrue($features->active('beta', $team));
        $this->assertFalse($features->active('beta', 43));
    }

    public function test_percentage_rollout_uses_the_user_id(): void
    {
        $features = $this->configure(['flags' => ['new-checkout' => ['percentage' => 30]]]);

        for ($id = 1; $id <= 50; $id++) {
            $expected = Flag::bucket('new-checkout', (string) $id) < 30;
            $this->assertSame($expected, $features->active('new-checkout', $id));
        }

        $this->assertSame(Flag::bucket('new-checkout', '9'), $features->bucket('new-checkout', 9));
        $this->assertNull($features->bucket('new-checkout', null));
    }

    public function test_all_some_and_when(): void
    {
        $features = $this->configure(['flags' => ['a' => true, 'b' => true, 'c' => false]]);

        $this->assertTrue($features->allActive(['a', 'b']));
        $this->assertFalse($features->allActive(['a', 'c']));
        $this->assertTrue($features->someActive(['c', 'b']));
        $this->assertFalse($features->someActive(['c', 'missing']));

        $this->assertSame('new', $features->when('a', fn () => 'new', fn () => 'old'));
        $this->assertSame('old', $features->when('c', fn () => 'new', fn () => 'old'));
        $this->assertNull($features->when('c', fn () => 'new'));
    }

    public function test_enable_and_disable_write_to_the_database(): void
    {
        Feature::enable('reports');

        $this->assertTrue(Feature::active('reports'));
        $this->assertDatabaseHas('feature_flags', ['name' => 'reports', 'enabled' => true]);

        Feature::disable('reports');

        $this->assertFalse(Feature::active('reports'));
        $this->assertDatabaseHas('feature_flags', ['name' => 'reports', 'enabled' => false]);
    }

    public function test_database_rows_override_config(): void
    {
        $features = $this->configure(['flags' => ['dark-mode' => ['enabled' => true, 'description' => 'From config']]]);

        $this->assertSame(Flag::SOURCE_CONFIG, $features->find('dark-mode')->source);

        $features->disable('dark-mode');

        $flag = $features->find('dark-mode');
        $this->assertFalse($features->active('dark-mode'));
        $this->assertSame(Flag::SOURCE_DATABASE, $flag->source);
        $this->assertSame('From config', $flag->description, 'config values are copied into the row');

        $features->forget('dark-mode');

        $this->assertTrue($features->active('dark-mode'));
        $this->assertDatabaseMissing('feature_flags', ['name' => 'dark-mode']);
    }

    public function test_rollout_enable_for_and_disable_for(): void
    {
        $ali = $this->user('ali@example.com');

        Feature::rollout('search', 0);
        $this->assertFalse(Feature::active('search', $ali));

        Feature::enableFor('search', $ali, 'qa@example.com');
        $this->assertTrue(Feature::active('search', $ali));
        $this->assertSame([(string) $ali->id, 'qa@example.com'], Feature::find('search')->users);

        Feature::disableFor('search', $ali);
        $this->assertFalse(Feature::active('search', $ali));
        $this->assertSame(['qa@example.com'], Feature::find('search')->users);

        Feature::rollout('search', 100);
        $this->assertTrue(Feature::active('search', $ali));
    }

    public function test_enable_for_on_a_new_flag_only_targets_those_users(): void
    {
        Feature::enableFor('beta', 1, 2);

        $this->assertTrue(Feature::active('beta', 1));
        $this->assertTrue(Feature::active('beta', 2));
        $this->assertFalse(Feature::active('beta', 3));
        $this->assertFalse(Feature::active('beta'));
    }

    public function test_emails_match_in_any_letter_case(): void
    {
        $qa = $this->user('qa@example.com');

        Feature::enableFor('beta', 'QA@Example.com');

        $this->assertTrue(Feature::active('beta', $qa));
        $this->assertTrue(Feature::active('beta', 'Qa@example.com'));
        $this->assertFalse(Feature::active('beta', 'other@example.com'));
    }

    public function test_disable_for_removes_a_user_listed_by_email(): void
    {
        $qa = $this->user('qa@example.com');

        Feature::enableFor('beta', 'QA@Example.com', 99);
        Feature::disableFor('beta', $qa);

        $this->assertSame(['99'], Feature::find('beta')->users);
        $this->assertFalse(Feature::active('beta', $qa));

        Feature::enableFor('beta', 'QA@Example.com');
        Feature::disableFor('beta', 'qa@example.com');
        $this->assertSame(['99'], Feature::find('beta')->users);
    }

    public function test_removing_the_last_user_does_not_release_the_flag_to_everyone(): void
    {
        Feature::enableFor('beta', 1, 2);
        Feature::disableFor('beta', 1, 2);

        $this->assertFalse(Feature::active('beta', 1));
        $this->assertFalse(Feature::active('beta', 3));
        $this->assertFalse(Feature::active('beta'));
        $this->assertSame('off', Feature::find('beta')->status());

        Feature::enableFor('beta', 3);
        $this->assertTrue(Feature::active('beta', 3));
        $this->assertFalse(Feature::active('beta', 1));
    }

    public function test_enable_for_nobody_does_not_release_the_flag_to_everyone(): void
    {
        $flag = Feature::enableFor('beta', []);

        $this->assertFalse($flag->enabled);
        $this->assertFalse(Feature::active('beta', 1));

        Feature::disable('wallet');
        Feature::enableFor('wallet', null, '');
        $this->assertFalse(Feature::active('wallet', 1));
    }

    public function test_disable_for_leaves_other_rules_alone(): void
    {
        Feature::enable('search');
        Feature::disableFor('search', 1);
        $this->assertTrue(Feature::active('search', 2), 'a flag without a user list stays on for everyone');

        Feature::rollout('wallet', 100);
        Feature::enableFor('wallet', 1);
        Feature::disableFor('wallet', 1);
        $this->assertSame(100, Feature::find('wallet')->percentage);
    }

    public function test_enable_keeps_rules_and_enable_for_everyone_clears_them(): void
    {
        Feature::rollout('search', 0);
        Feature::environments('search', ['staging']);
        Feature::disable('search');
        Feature::enable('search');

        $this->assertSame(0, Feature::find('search')->percentage);
        $this->assertSame(['staging'], Feature::find('search')->environments);

        Feature::enableForEveryone('search');

        $flag = Feature::find('search');
        $this->assertNull($flag->percentage);
        $this->assertSame([], $flag->environments);
        $this->assertSame('on', $flag->status());
    }

    public function test_describe(): void
    {
        Feature::describe('search', 'New search page');

        $this->assertSame('New search page', Feature::find('search')->description);
        $this->assertFalse(Feature::active('search'), 'describing a new flag does not turn it on');
    }

    public function test_all_merges_and_sorts(): void
    {
        $features = $this->configure(['flags' => ['zeta' => true, 'alpha' => false]]);
        $features->enable('middle');

        $this->assertSame(['alpha', 'middle', 'zeta'], array_keys($features->all()));
        $this->assertTrue($features->exists('middle'));
        $this->assertFalse($features->exists('nope'));
    }

    public function test_config_driver_is_read_only(): void
    {
        $features = $this->configure(['driver' => 'config', 'flags' => ['a' => true]]);

        FeatureFlag::create(['name' => 'a', 'enabled' => false]);
        $this->assertTrue($features->active('a'), 'database rows are ignored');

        $this->expectException(ReadOnlyFlags::class);
        $features->enable('b');
    }

    public function test_missing_table_is_treated_as_empty(): void
    {
        \Illuminate\Support\Facades\Schema::drop('feature_flags');

        $features = $this->configure(['flags' => ['a' => true]]);

        $this->assertTrue($features->active('a'));
        $this->assertFalse($features->active('b'));
    }
}
