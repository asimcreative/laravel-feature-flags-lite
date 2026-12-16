<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Tests\Unit;

use AsimCreative\FeatureFlags\Flag;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FlagTest extends TestCase
{
    public function test_boolean_config_values(): void
    {
        $this->assertTrue(Flag::fromConfig('a', true)->isActiveFor([], 'production'));
        $this->assertFalse(Flag::fromConfig('a', false)->isActiveFor(['1'], 'production'));
        $this->assertFalse(Flag::fromConfig('a', null)->isActiveFor(['1'], 'production'));
    }

    public function test_array_without_rules_is_on_for_everyone(): void
    {
        $flag = Flag::fromConfig('a', []);

        $this->assertTrue($flag->isActiveFor([], 'production'));
        $this->assertTrue($flag->isActiveFor(['7'], 'production'));
    }

    public function test_enabled_false_wins_over_everything(): void
    {
        $flag = Flag::fromConfig('a', ['enabled' => false, 'users' => [1], 'percentage' => 100]);

        $this->assertFalse($flag->isActiveFor(['1'], 'production'));
    }

    public function test_environments(): void
    {
        $flag = Flag::fromConfig('a', ['environments' => ['local', 'staging']]);

        $this->assertTrue($flag->isActiveFor([], 'local'));
        $this->assertTrue($flag->isActiveFor([], 'staging'));
        $this->assertFalse($flag->isActiveFor([], 'production'));
    }

    public function test_environment_rule_also_applies_to_listed_users(): void
    {
        $flag = Flag::fromConfig('a', ['environments' => 'staging', 'users' => [1]]);

        $this->assertFalse($flag->isActiveFor(['1'], 'production'));
        $this->assertTrue($flag->isActiveFor(['1'], 'staging'));
    }

    public function test_user_list_only(): void
    {
        $flag = Flag::fromConfig('a', ['users' => [1, 'qa@example.com']]);

        $this->assertTrue($flag->isActiveFor(['1'], 'production'));
        $this->assertTrue($flag->isActiveFor(['9', 'qa@example.com'], 'production'));
        $this->assertFalse($flag->isActiveFor(['2'], 'production'));
        $this->assertFalse($flag->isActiveFor([], 'production'));
    }

    public function test_percentage_and_users_combine(): void
    {
        $flag = Flag::fromConfig('a', ['users' => [5], 'percentage' => 0]);

        $this->assertTrue($flag->isActiveFor(['5'], 'production'));
        $this->assertFalse($flag->isActiveFor(['6'], 'production'));
    }

    public function test_percentage_edges(): void
    {
        $none = Flag::fromConfig('a', ['percentage' => 0]);
        $all = Flag::fromConfig('a', ['percentage' => 100]);

        for ($id = 1; $id <= 200; $id++) {
            $this->assertFalse($none->isActiveFor([(string) $id], 'production'));
            $this->assertTrue($all->isActiveFor([(string) $id], 'production'));
        }

        $this->assertTrue($all->isActiveFor([], 'production'), '100% includes guests');
        $this->assertFalse(Flag::fromConfig('a', ['percentage' => 99])->isActiveFor([], 'production'), 'guests have no bucket');
    }

    public function test_bucket_is_stable_and_in_range(): void
    {
        for ($id = 1; $id <= 500; $id++) {
            $bucket = Flag::bucket('new-checkout', (string) $id);

            $this->assertGreaterThanOrEqual(0, $bucket);
            $this->assertLessThan(100, $bucket);
            $this->assertSame($bucket, Flag::bucket('new-checkout', (string) $id));
        }
    }

    public function test_percentage_is_close_to_the_requested_share(): void
    {
        $flag = Flag::fromConfig('new-checkout', ['percentage' => 25]);
        $on = 0;

        for ($id = 1; $id <= 10000; $id++) {
            $on += $flag->isActiveFor([(string) $id], 'production') ? 1 : 0;
        }

        $this->assertEqualsWithDelta(2500, $on, 200);
    }

    public function test_raising_the_percentage_keeps_existing_users(): void
    {
        $ten = Flag::fromConfig('a', ['percentage' => 10]);
        $twenty = Flag::fromConfig('a', ['percentage' => 20]);

        for ($id = 1; $id <= 2000; $id++) {
            if ($ten->isActiveFor([(string) $id], 'production')) {
                $this->assertTrue($twenty->isActiveFor([(string) $id], 'production'), "User {$id} lost the flag");
            }
        }
    }

    public function test_each_flag_picks_different_users(): void
    {
        $same = 0;

        for ($id = 1; $id <= 1000; $id++) {
            $same += Flag::bucket('flag-a', (string) $id) === Flag::bucket('flag-b', (string) $id) ? 1 : 0;
        }

        $this->assertLessThan(50, $same);
    }

    /**
     * @return array<string, array{bool|array<string, mixed>, string}>
     */
    public static function statuses(): array
    {
        return [
            'on' => [true, 'on'],
            'off' => [false, 'off'],
            'percentage' => [['percentage' => 30], 'partial'],
            'full percentage' => [['percentage' => 100], 'on'],
            'zero percentage' => [['percentage' => 0], 'off'],
            'users' => [['users' => [1]], 'partial'],
            'environments' => [['environments' => ['local']], 'partial'],
            'disabled with rules' => [['enabled' => false, 'users' => [1]], 'off'],
        ];
    }

    /**
     * @param  bool|array<string, mixed>  $config
     */
    #[DataProvider('statuses')]
    public function test_status(bool|array $config, string $status): void
    {
        $this->assertSame($status, Flag::fromConfig('a', $config)->status());
    }

    public function test_percentage_must_be_in_range(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Flag::fromConfig('a', ['percentage' => 150]);
    }

    public function test_user_and_environment_lists_are_cleaned(): void
    {
        $flag = Flag::fromConfig('a', ['users' => [1, '1', null, '', 2], 'environments' => 'local']);

        $this->assertSame(['1', '2'], $flag->users);
        $this->assertSame(['local'], $flag->environments);
    }

    public function test_with_returns_a_changed_copy(): void
    {
        $flag = Flag::fromConfig('a', ['percentage' => 10, 'description' => 'Test']);
        $changed = $flag->with(['percentage' => 50, 'source' => Flag::SOURCE_DATABASE]);

        $this->assertSame(10, $flag->percentage);
        $this->assertSame(50, $changed->percentage);
        $this->assertSame('Test', $changed->description);
        $this->assertSame(Flag::SOURCE_DATABASE, $changed->source);
    }
}
