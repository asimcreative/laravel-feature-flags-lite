# Changelog

All notable changes to `asimcreative/laravel-feature-flags-lite` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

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
