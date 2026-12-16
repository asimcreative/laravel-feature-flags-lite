<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Console;

use AsimCreative\FeatureFlags\FeatureManager;
use AsimCreative\FeatureFlags\Flag;
use Illuminate\Console\Command;

class FeatureListCommand extends Command
{
    protected $signature = 'feature:list {--json : Print the flags as JSON}';

    protected $description = 'List feature flags and who they are on for';

    public function handle(FeatureManager $features): int
    {
        $flags = $features->all();

        if ($this->option('json')) {
            $this->line((string) json_encode(
                array_map(static fn (Flag $flag): array => $flag->toArray() + ['status' => $flag->status(), 'source' => $flag->source], $flags),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));

            return self::SUCCESS;
        }

        if ($flags === []) {
            $this->components->info('No feature flags yet. Add some to config/feature-flags.php or run: php artisan feature:on <name>');

            return self::SUCCESS;
        }

        $this->table(
            ['Name', 'Status', 'Percentage', 'Users', 'Environments', 'Source', 'Description'],
            array_map(static fn (Flag $flag): array => [
                $flag->name,
                $flag->status(),
                $flag->percentage === null ? '-' : $flag->percentage.'%',
                $flag->users === [] ? '-' : implode(', ', $flag->users),
                $flag->environments === [] ? 'all' : implode(', ', $flag->environments),
                $flag->source,
                $flag->description ?? '',
            ], array_values($flags)),
        );

        return self::SUCCESS;
    }
}
