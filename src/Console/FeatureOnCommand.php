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
        {--environment=* : Only allow the feature in these environments}
        {--everyone : Clear user, percentage and environment rules}
        {--description= : A note shown by feature:list}';

    protected $description = 'Turn a feature flag on, for everyone or for some users';

    public function handle(FeatureManager $features): int
    {
        $name = (string) $this->argument('name');
        $percentage = $this->option('percentage');

        // Validate before writing anything: a typo must not leave the flag
        // switched on for everyone.
        if ($percentage !== null && (preg_match('/^\d+$/', (string) $percentage) !== 1 || (int) $percentage > 100)) {
            $this->components->error('The percentage must be a whole number from 0 to 100.');

            return self::FAILURE;
        }

        // "--user=$ID" with an unset variable must not turn the flag on for everyone.
        if (in_array('', array_map(static fn (mixed $user): string => trim((string) $user), $this->option('user')), true)) {
            $this->components->error('The --user option needs a user id or email.');

            return self::FAILURE;
        }

        try {
            $flag = $this->option('everyone') ? $features->enableForEveryone($name) : $features->enable($name);

            if ($percentage !== null) {
                $flag = $features->rollout($name, (int) $percentage);
            }

            if ($this->option('user') !== []) {
                $flag = $features->enableFor($name, $this->option('user'));
            }

            if ($this->option('environment') !== []) {
                $flag = $features->environments($name, $this->option('environment'));
            }

            if ($this->option('description') !== null) {
                $flag = $features->describe($name, (string) $this->option('description'));
            }
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Feature [{$name}] is on".$this->summary($flag).'.');

        return self::SUCCESS;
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
