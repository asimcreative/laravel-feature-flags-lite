<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags;

use AsimCreative\FeatureFlags\Exceptions\ReadOnlyFlags;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Throwable;

class FeatureManager
{
    /** @var array<string, Flag>|null */
    private ?array $flags = null;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly Container $app,
        private readonly array $config,
    ) {}

    /**
     * Is the feature on for this user? Without a user, the signed-in user is used.
     */
    public function active(string $name, mixed $user = null): bool
    {
        $flag = $this->find($name);

        if ($flag === null) {
            return (bool) ($this->config['default'] ?? false);
        }

        return $flag->isActiveFor($this->identifiers($user ?? $this->currentUser()), $this->environment());
    }

    public function inactive(string $name, mixed $user = null): bool
    {
        return ! $this->active($name, $user);
    }

    /**
     * @param  array<int, string>  $names
     */
    public function allActive(array $names, mixed $user = null): bool
    {
        foreach ($names as $name) {
            if (! $this->active($name, $user)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $names
     */
    public function someActive(array $names, mixed $user = null): bool
    {
        foreach ($names as $name) {
            if ($this->active($name, $user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run the first callback when the feature is on, the second when it is off.
     *
     * @template TOn
     * @template TOff
     *
     * @param  Closure(): TOn  $whenActive
     * @param  (Closure(): TOff)|null  $whenInactive
     * @return TOn|TOff|null
     */
    public function when(string $name, Closure $whenActive, ?Closure $whenInactive = null, mixed $user = null): mixed
    {
        if ($this->active($name, $user)) {
            return $whenActive();
        }

        return $whenInactive !== null ? $whenInactive() : null;
    }

    /**
     * Turn a feature on. Existing user, percentage and environment rules are kept.
     */
    public function enable(string $name): Flag
    {
        return $this->write($name, ['enabled' => true]);
    }

    /**
     * Turn a feature off for everyone (kill switch).
     */
    public function disable(string $name): Flag
    {
        return $this->write($name, ['enabled' => false]);
    }

    /**
     * Turn a feature on for everyone, clearing user, percentage and environment rules.
     */
    public function enableForEveryone(string $name): Flag
    {
        return $this->write($name, ['enabled' => true, 'users' => [], 'percentage' => null, 'environments' => []]);
    }

    /**
     * Roll a feature out to a share (0-100) of signed-in users.
     */
    public function rollout(string $name, int $percentage): Flag
    {
        return $this->write($name, ['enabled' => true, 'percentage' => $percentage]);
    }

    /**
     * Give the feature to these users (models, ids or emails). Turns the flag on.
     *
     * Note: a flag with a user list and no percentage is only on for those
     * users, so calling this on a flag that was on for everyone narrows it.
     *
     * When there is nobody to add (an empty array, say) and the flag has no
     * user list or percentage, nothing is written: enabling it would release
     * it to everyone.
     */
    public function enableFor(string $name, mixed ...$users): Flag
    {
        $flag = $this->find($name);
        $current = $flag->users ?? [];
        $add = $this->userKeys($users);

        if ($add === [] && $current === [] && $flag?->percentage === null) {
            $this->guardWritable($name);

            return $flag ?? new Flag($name, enabled: false);
        }

        return $this->write($name, [
            'enabled' => true,
            'users' => array_values(array_unique([...$current, ...$add])),
        ]);
    }

    /**
     * Remove users from the feature's user list, whether they are listed by id or by email.
     *
     * Without users and a percentage a flag is on for everyone, so removing the
     * last user of such a flag sets the percentage to 0: the feature is then on
     * for nobody instead of being released to all.
     */
    public function disableFor(string $name, mixed ...$users): Flag
    {
        $flag = $this->find($name);
        $current = $flag->users ?? [];
        $remove = Flag::foldEmails($this->userKeys($users, all: true));
        $keep = static fn (string $user): bool => array_intersect(Flag::foldEmails([$user]), $remove) === [];
        $changes = ['users' => array_values(array_filter($current, $keep))];

        if ($current !== [] && $changes['users'] === [] && $flag?->percentage === null) {
            $changes['percentage'] = 0;
        }

        return $this->write($name, $changes);
    }

    /**
     * Only allow the feature in these environments. An empty list allows all.
     *
     * @param  array<int, string>|string  $environments
     */
    public function environments(string $name, array|string $environments): Flag
    {
        return $this->write($name, ['environments' => (array) $environments]);
    }

    /**
     * Set the note shown by feature:list.
     */
    public function describe(string $name, ?string $description): Flag
    {
        return $this->write($name, ['description' => $description]);
    }

    /**
     * Delete the database row, so the config value (or the default) applies again.
     */
    public function forget(string $name): void
    {
        $this->guardWritable($name);

        FeatureFlag::query()->where('name', $name)->delete();

        $this->flushCache();
    }

    public function find(string $name): ?Flag
    {
        return $this->flags()[$name] ?? null;
    }

    public function exists(string $name): bool
    {
        return $this->find($name) !== null;
    }

    /**
     * Every known flag, config and database merged, sorted by name.
     *
     * @return array<string, Flag>
     */
    public function all(): array
    {
        $flags = $this->flags();
        ksort($flags);

        return $flags;
    }

    /**
     * The stable 0-99 bucket a user falls into for a flag.
     */
    public function bucket(string $name, mixed $user): ?int
    {
        $id = $this->identifiers($user)[0] ?? null;

        return $id === null ? null : Flag::bucket($name, $id);
    }

    public function flushCache(): void
    {
        $this->flags = null;

        if ($this->usesDatabase()) {
            $this->cache()->forget($this->cacheKey());
        }
    }

    public function usesDatabase(): bool
    {
        return ($this->config['driver'] ?? 'database') === 'database';
    }

    /**
     * Config flags, overridden by database rows with the same name.
     *
     * @return array<string, Flag>
     */
    protected function flags(): array
    {
        if ($this->flags !== null) {
            return $this->flags;
        }

        $flags = [];

        foreach ((array) ($this->config['flags'] ?? []) as $name => $value) {
            $flags[(string) $name] = Flag::fromConfig((string) $name, $value);
        }

        if ($this->usesDatabase()) {
            foreach ($this->databaseRows() as $name => $row) {
                $flags[$name] = Flag::fromConfig($name, $row, Flag::SOURCE_DATABASE);
            }
        }

        return $this->flags = $flags;
    }

    /**
     * All rows with one query, through the cache.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function databaseRows(): array
    {
        $cacheEnabled = (bool) ($this->config['cache']['enabled'] ?? true);

        if ($cacheEnabled) {
            $cached = $this->cache()->get($this->cacheKey());

            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            $rows = FeatureFlag::query()->get()
                ->mapWithKeys(static fn (FeatureFlag $row): array => [$row->name => $row->toFlag()->toArray()])
                ->all();
        } catch (QueryException $e) {
            // The table is missing (not migrated yet) or the database is down:
            // behave as if it were empty for this request, log it, and cache
            // nothing so the next request tries the database again.
            $this->app->make('log')->warning('Feature flags could not be read from the database; using config flags only.', [
                'exception' => $e,
            ]);

            return [];
        }

        if ($cacheEnabled) {
            $this->cache()->put($this->cacheKey(), $rows, (int) ($this->config['cache']['ttl'] ?? 3600));
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function write(string $name, array $changes): Flag
    {
        $this->guardWritable($name);

        $base = $this->find($name) ?? new Flag($name, enabled: false);
        $flag = $base->with($changes + ['source' => Flag::SOURCE_DATABASE]);

        FeatureFlag::query()->updateOrCreate(['name' => $name], [
            'enabled' => $flag->enabled,
            'users' => $flag->users === [] ? null : $flag->users,
            'percentage' => $flag->percentage,
            'environments' => $flag->environments === [] ? null : $flag->environments,
            'description' => $flag->description,
        ]);

        $this->flushCache();

        return $flag;
    }

    protected function guardWritable(string $name): void
    {
        if (! $this->usesDatabase()) {
            throw ReadOnlyFlags::configDriver($name);
        }
    }

    /**
     * Every value a user can be matched on: the id first (used for the
     * percentage hash), then the email if the user has one.
     *
     * @return list<string>
     */
    protected function identifiers(mixed $user): array
    {
        if ($user === null || $user === '' || $user === false) {
            return [];
        }

        if (is_scalar($user)) {
            return [(string) $user];
        }

        if (! is_object($user)) {
            return [];
        }

        $ids = [];

        // Models have __toString() (JSON), so they are checked before Stringable.
        if (method_exists($user, 'featureFlagIdentifier')) {
            $ids[] = (string) $user->featureFlagIdentifier();
        } elseif ($user instanceof Authenticatable) {
            $ids[] = (string) $user->getAuthIdentifier();
        } elseif ($user instanceof Model) {
            $ids[] = (string) $user->getKey();
        } elseif ($user instanceof \Stringable) {
            return [(string) $user];
        }

        $email = $user instanceof Model ? $user->getAttribute('email') : ($user->email ?? null);

        if (is_string($email) && $email !== '') {
            $ids[] = $email;
            $ids[] = strtolower($email);
        }

        return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
    }

    /**
     * @param  array<int, mixed>  $users
     * @param  bool  $all  Every value a user can be matched on, not only the first (the id).
     * @return list<string>
     */
    protected function userKeys(array $users, bool $all = false): array
    {
        $keys = [];

        foreach ($users as $user) {
            foreach (is_array($user) ? $user : [$user] as $one) {
                $ids = $this->identifiers($one);
                array_push($keys, ...($all ? $ids : array_slice($ids, 0, 1)));
            }
        }

        return $keys;
    }

    protected function currentUser(): mixed
    {
        try {
            return $this->app->make('auth')->user();
        } catch (Throwable) {
            return null;
        }
    }

    protected function environment(): string
    {
        return (string) $this->app->make('config')->get('app.env', 'production');
    }

    protected function cache(): Cache
    {
        return $this->app->make(CacheFactory::class)->store($this->config['cache']['store'] ?? null);
    }

    protected function cacheKey(): string
    {
        return (string) ($this->config['cache']['key'] ?? 'feature-flags');
    }
}
