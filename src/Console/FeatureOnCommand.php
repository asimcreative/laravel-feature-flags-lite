<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Console;

use AsimCreative\FeatureFlags\FeatureManager;
use AsimCreative\FeatureFlags\Flag;
use Illuminate\Console\Command;
use InvalidArgumentException;

class FeatureOnCommand extends Command
{
    protected $signature = 'feature:on
        {name : The feature flag name}
        {--percentage= : Roll out to this share (0-100) of signed-in users}
        {--user=* : Give the feature to these user ids or emails}
        {--env=* : Only allow the feature in these environments}
        {--everyone : Clear user, percentage and environment rules}
        {--description= : A note shown by feature:list}';

    protected $description = 'Turn a feature flag on, for everyone or for some users';

    public function handle(FeatureManager $features): int
    {
        $name = (string) $this->argument('name');

        try {
            $flag = $this->option('everyone') ? $features->enableForEveryone($name) : $features->enable($name);

            if ($this->option('percentage') !== null) {
                $percentage = $this->option('percentage');

                if (! is_numeric($percentage)) {
                    $this->components->error('The percentage must be a number from 0 to 100.');

                    return self::FAILURE;
                }

                $flag = $features->rollout($name, (int) $percentage);
            }

            if ($this->option('user') !== []) {
                $flag = $features->enableFor($name, $this->option('user'));
            }

            if ($this->option('env') !== []) {
                $flag = $features->environments($name, $this->option('env'));
            }

            if ($this->option('description') !== null) {
                $flag = $this->describe($features, $flag, (string) $this->option('description'));
            }
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Feature [{$name}] is on".$this->summary($flag).'.');

        return self::SUCCESS;
    }

    private function describe(FeatureManager $features, Flag $flag, string $description): Flag
    {
        \AsimCreative\FeatureFlags\FeatureFlag::query()
            ->where('name', $flag->name)
            ->update(['description' => $description]);

        $features->flushCache();

        return $features->find($flag->name) ?? $flag;
    }

    private function summary(Flag $flag): string
    {
        $parts = [];

        if ($flag->percentage !== null && $flag->percentage < 100) {
            $parts[] = "{$flag->percentage}% of users";
        }

        if ($flag->users !== []) {
            $parts[] = count($flag->users).' listed '.(count($flag->users) === 1 ? 'user' : 'users');
        }

        if ($flag->environments !== []) {
            $parts[] = 'in '.implode(', ', $flag->environments);
        }

        return $parts === [] ? ' for everyone' : ' for '.implode(', ', $parts);
    }
}
