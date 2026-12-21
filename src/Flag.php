<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags;

use InvalidArgumentException;

/**
 * One feature flag and the rules that decide who gets it.
 *
 * The rules are checked in this order:
 *
 *  1. enabled = false        off for everyone (kill switch)
 *  2. environments           off outside the listed environments
 *  3. users                  on for every listed user
 *  4. percentage             on for that share of signed-in users
 *  5. users only, no percent off for everyone else
 *  6. otherwise              on for everyone
 */
final class Flag
{
    public const SOURCE_CONFIG = 'config';

    public const SOURCE_DATABASE = 'database';

    /**
     * @param  list<string>  $users
     * @param  list<string>  $environments
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $enabled = true,
        public readonly array $users = [],
        public readonly ?int $percentage = null,
        public readonly array $environments = [],
        public readonly ?string $description = null,
        public readonly string $source = self::SOURCE_CONFIG,
    ) {
        if ($percentage !== null && ($percentage < 0 || $percentage > 100)) {
            throw new InvalidArgumentException("The percentage for feature [{$name}] must be between 0 and 100.");
        }
    }

    /**
     * Build a flag from a config value: a boolean or an array of rules.
     *
     * @param  bool|array<string, mixed>|null  $value
     */
    public static function fromConfig(string $name, bool|array|null $value, string $source = self::SOURCE_CONFIG): self
    {
        if (! is_array($value)) {
            return new self($name, (bool) $value, source: $source);
        }

        $percentage = $value['percentage'] ?? null;

        return new self(
            name: $name,
            enabled: (bool) ($value['enabled'] ?? true),
            users: self::stringList($value['users'] ?? []),
            percentage: $percentage === null || $percentage === '' ? null : (int) $percentage,
            environments: self::stringList($value['environments'] ?? []),
            description: isset($value['description']) ? (string) $value['description'] : null,
            source: $source,
        );
    }

    /**
     * Is the flag on for this user identifier (or guest, when null)?
     *
     * @param  list<string>  $identifiers  Every value the user can be matched on (id, email).
     */
    public function isActiveFor(array $identifiers, string $environment): bool
    {
        if (! $this->enabled) {
            return false;
        }

        if ($this->environments !== [] && ! in_array($environment, $this->environments, true)) {
            return false;
        }

        if ($this->users !== [] && array_intersect(self::foldEmails($identifiers), self::foldEmails($this->users)) !== []) {
            return true;
        }

        if ($this->percentage !== null) {
            if ($this->percentage >= 100) {
                return true;
            }

            $id = $identifiers[0] ?? null;

            return $id !== null && self::bucket($this->name, $id) < $this->percentage;
        }

        return $this->users === [];
    }

    /**
     * A stable number from 0 to 99 for a flag and user.
     *
     * The flag name is part of the hash, so each flag picks a different
     * group of users. Raising the percentage only ever adds users: anyone
     * who had the flag at 10% still has it at 20%.
     */
    public static function bucket(string $flag, string $identifier): int
    {
        return (int) (hexdec(substr(hash('sha256', $flag.'|'.$identifier), 0, 8)) % 100);
    }

    /**
     * A short status word for listings: on, off or partial.
     */
    public function status(): string
    {
        if (! $this->enabled || $this->percentage === 0 && $this->users === []) {
            return 'off';
        }

        if ($this->users !== [] || ($this->percentage !== null && $this->percentage < 100) || $this->environments !== []) {
            return 'partial';
        }

        return 'on';
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        return self::fromConfig($this->name, array_merge($this->toArray(), $changes), $changes['source'] ?? $this->source);
    }

    /**
     * @return array{enabled: bool, users: list<string>, percentage: int|null, environments: list<string>, description: string|null}
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'users' => $this->users,
            'percentage' => $this->percentage,
            'environments' => $this->environments,
            'description' => $this->description,
        ];
    }

    /**
     * Email addresses in lower case, so they match however they were typed. Ids are left alone.
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    public static function foldEmails(array $values): array
    {
        return array_map(static fn (string $value): string => str_contains($value, '@') ? strtolower($value) : $value, $values);
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $values): array
    {
        $values = is_array($values) ? $values : [$values];

        return array_values(array_unique(array_map(
            static fn (mixed $value): string => (string) $value,
            array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== ''),
        )));
    }
}
