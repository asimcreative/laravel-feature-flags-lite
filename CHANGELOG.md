# Changelog

All notable changes to `asimcreative/laravel-feature-flags-lite` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## 1.0.3 - 2026-12-30

### Fixed

- `Feature::enableFor()` with nobody to add (an empty array, `null` or an empty string) turned a flag without a user list or percentage on for everyone. It now writes nothing in that case.
- `feature:on` with an empty `--user=` (an unset shell variable, say) switched the flag on for everyone. It now fails before writing anything.

## 1.0.2 - 2026-12-21

### Fixed

- `feature:on` now checks `--percentage` before it writes anything. Before, an invalid value such as `lots` or `120` was reported as an error only after the flag had already been switched on, so a typo could turn a disabled flag on for everyone. Fractions such as `12.5` are now refused instead of being rounded down.
- Removing the last user from a flag that was only on for listed users (`Feature::disableFor()` or `feature:off beta --user=7`) switched the feature on for everyone, because an empty list without a percentage means "everyone". The flag now gets a percentage of 0, so it is on for nobody.
- Users listed by email are matched in any letter case: `QA@Example.com` in the list did not match a user stored as `qa@example.com`.
- `Feature::disableFor($flag, $user)` with a user model now also removes that user when they are listed by email. Before, only the id was looked for, so the user silently kept the feature.

## 1.0.1 - 2026-12-16

### Fixed

- A database error while loading flags (missing table, lost connection) no longer caches an empty result for the whole cache TTL. Nothing is cached, so the next request reads the database again.

### Changed

- That database error is now logged as a warning instead of being swallowed silently.
- README: install from GitHub through a Composer VCS repository (the package is not on Packagist yet); removed the Packagist and static test-count badges.

## 1.0.0 - 2026-12-16

### Added

- Feature flags defined in config, in a `feature_flags` table, or both (database rows override config).
- Rules: global on/off and kill switch, per-user targeting by id or email, stable percentage rollouts (SHA-256 buckets per flag and user), environment-only flags.
- `Feature` facade: `active`, `inactive`, `allActive`, `someActive`, `when`, `enable`, `disable`, `enableForEveryone`, `rollout`, `enableFor`, `disableFor`, `environments`, `describe`, `forget`, `find`, `all`, `bucket`, `flushCache`.
- `@feature`, `@elsefeature`, `@unlessfeature` Blade directives.
- `feature:` route middleware (all listed flags required) with configurable status code or redirect.
- `HasFeatures` model trait: `$user->hasFeature()` and `lacksFeature()`.
- Artisan commands `feature:on`, `feature:off` and `feature:list` (table or JSON).
- One-query loading, single cache key with configurable store and TTL, cleared on every write; missing table treated as empty.
- Read-only `config` driver.
- Support for Laravel 12 and 13 on PHP 8.2+.
