<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Console;

use AsimCreative\FeatureFlags\FeatureManager;
use Illuminate\Console\Command;

class FeatureOffCommand extends Command
{
    protected $signature = 'feature:off
        {name : The feature flag name}
        {--user=* : Only remove these user ids or emails from the flag}
        {--forget : Delete the database row so the config value applies again}';

    protected $description = 'Turn a feature flag off, or remove users from it';

    public function handle(FeatureManager $features): int
    {
        $name = (string) $this->argument('name');

        if ($this->option('forget')) {
            $features->forget($name);
            $this->components->info("Feature [{$name}] was removed from the database.");

            return self::SUCCESS;
        }

        if ($this->option('user') !== []) {
            $features->disableFor($name, $this->option('user'));
            $this->components->info('Removed '.count($this->option('user'))." user(s) from feature [{$name}].");

            return self::SUCCESS;
        }

        $features->disable($name);
        $this->components->info("Feature [{$name}] is off for everyone.");

        return self::SUCCESS;
    }
}
