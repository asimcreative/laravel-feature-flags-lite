# Laravel Feature Flags Lite: lightweight feature flags and percentage rollouts for Laravel

Laravel Feature Flags Lite is a free, open-source feature flag package for Laravel 12 and 13 that turns features on and off without a deploy: globally, for listed users, for a stable percentage of users, or only in some environments. Flags live in your config file, in the database, or both, and are served from one cached query. It is built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

[![CI](https://github.com/asimcreative/laravel-feature-flags-lite/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/laravel-feature-flags-lite/actions/workflows/ci.yml) [![Latest Version](https://img.shields.io/packagist/v/asimcreative/laravel-feature-flags-lite.svg)](https://packagist.org/packages/asimcreative/laravel-feature-flags-lite) [![Total Downloads](https://img.shields.io/packagist/dt/asimcreative/laravel-feature-flags-lite.svg)](https://packagist.org/packages/asimcreative/laravel-feature-flags-lite) [![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net) [![Laravel](https://img.shields.io/badge/Laravel-12.x%20%7C%2013.x-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com) [![License: MIT](https://img.shields.io/badge/License-MIT-00dca0?style=flat-square)](LICENSE)

```bash
composer require asimcreative/laravel-feature-flags-lite
```

```php
if (Feature::active('new-checkout')) {
    // the new one-page checkout
}
```

```blade
@feature('new-checkout')
    <x-checkout.one-page />
@else
    <x-checkout.classic />
@endfeature
```

```bash
php artisan feature:on new-checkout --percentage=25
```

## Contents

- [Features](#features)
- [Installation](#installation)
- [Defining flags](#defining-flags)
- [How a flag is decided](#how-a-flag-is-decided)
- [Checking flags](#checking-flags)
- [Blade directive](#blade-directive)
- [Route middleware](#route-middleware)
- [Changing flags at runtime](#changing-flags-at-runtime)
- [Artisan commands](#artisan-commands)
- [Caching](#caching)
- [Configuration](#configuration)
- [FAQ](#faq)
- [Testing](#testing)
- [License](#license)

## Features

- **Global** on/off switches, and a kill switch that beats every other rule
- **Per-user** targeting by id or email
- **Percentage rollouts** with stable hashing: a user keeps their answer between requests, and raising 10% to 20% only adds users
- **Environment** flags: `local` and `staging` only, for example
- **Config or database**: config holds the defaults, database rows override them (or use config only)
- `Feature` facade, `@feature` Blade directive, `feature:` route middleware, `$user->hasFeature()`
- Artisan: `feature:on`, `feature:off`, `feature:list`
- One query for all flags, cached under one key, cleared on every write; safe before the table is migrated
- Laravel 12 and 13, PHP 8.2+, no other dependencies

## Installation

```bash
composer require asimcreative/laravel-feature-flags-lite
```

To store flags in the database (the default driver), publish and run the migration:

```bash
php artisan vendor:publish --tag=feature-flags-migrations
php artisan migrate
```

Publish the config file if you want to define flags in code or change defaults:

```bash
php artisan vendor:publish --tag=feature-flags-config
```

**Requirements:** PHP 8.2+, Laravel 12 or 13.

## Defining flags

In `config/feature-flags.php`. A flag is a boolean or an array of rules:

```php
'flags' => [
    // On for everyone
    'dark-mode' => true,

    // Off for everyone
    'old-reports' => false,

    // 25% of signed-in users, plus two named testers
    'new-checkout' => [
        'percentage' => 25,
        'users' => [1, 'qa@example.com'],
        'description' => 'One-page checkout with COD and JazzCash',
    ],

    // Only in these environments
    'debug-toolbar' => ['environments' => ['local', 'staging']],

    // Only for these users
    'beta-dashboard' => ['users' => [1, 2, 3]],

    // Kill switch: off, whatever the other rules say
    'payments-v2' => ['enabled' => false, 'percentage' => 50],
],
```

With the `database` driver you can also create flags with no config at all, using the facade or `php artisan feature:on`.

## How a flag is decided

The rules are checked in this order. The first one that gives an answer wins:

| # | Rule | Result |
| :-- | :--- | :--- |
| 1 | Flag is not in config or database | `default` from config (`false`) |
| 2 | `enabled` is `false` | **off** for everyone |
| 3 | `environments` is set and the app is not in one of them | **off** |
| 4 | The user is in `users` (by id, or by email in any letter case) | **on** |
| 5 | `percentage` is set | **on** if the user's bucket (0-99) is below it; guests are off unless it is 100 |
| 6 | `users` is set (and no percentage) | **off** for everyone else |
| 7 | Otherwise | **on** for everyone |

**Stable percentages.** Each user gets a bucket from 0 to 99, made from a SHA-256 hash of the flag name and the user id. The same user always lands in the same bucket, so the feature does not flicker between requests or servers. Because the flag name is part of the hash, a 10% rollout of one flag reaches a different 10% of users than another flag.

## Checking flags

Without a user, the signed-in user is used.

```php
use AsimCreative\FeatureFlags\Facades\Feature;

Feature::active('new-checkout');            // signed-in user (or guest)
Feature::active('new-checkout', $user);     // a specific user model
Feature::active('new-checkout', 42);        // a user id
Feature::active('new-checkout', 'qa@example.com');
Feature::inactive('new-checkout');

Feature::allActive(['new-checkout', 'wallet']);
Feature::someActive(['new-checkout', 'wallet']);

$view = Feature::when('new-checkout',
    fn () => view('checkout.one-page'),
    fn () => view('checkout.classic'),
);
```

On your User model:

```php
use AsimCreative\FeatureFlags\Concerns\HasFeatures;

class User extends Authenticatable
{
    use HasFeatures;
}

$user->hasFeature('new-checkout');
$user->lacksFeature('new-checkout');
```

Flags for something other than a user (a team, a shop) work too. Give the object a `featureFlagIdentifier()` method and pass it in:

```php
class Shop extends Model
{
    public function featureFlagIdentifier(): string
    {
        return 'shop-'.$this->id;
    }
}

Feature::active('wholesale-prices', $shop);
```

## Blade directive

```blade
@feature('new-checkout')
    <a href="/checkout/new">Try the new checkout</a>
@endfeature

@feature('wallet')
    Wallet
@elsefeature('cod')
    Cash on delivery
@else
    Card only
@endfeature

@unlessfeature('dark-mode')
    <link rel="stylesheet" href="/light.css">
@endfeature

{{-- For a user other than the signed-in one --}}
@feature('beta-dashboard', $member)
    ...
@endfeature
```

## Route middleware

```php
Route::get('/checkout/new', NewCheckoutController::class)
    ->middleware('feature:new-checkout');

// Every listed feature must be on
Route::middleware('feature:wallet,new-checkout')->group(function () {
    // ...
});

// Or build the string from the class
use AsimCreative\FeatureFlags\Http\Middleware\EnsureFeatureIsActive;

Route::get('/reports', ReportController::class)
    ->middleware(EnsureFeatureIsActive::using('reports'));
```

When a flag is off, the middleware responds with **404** so unreleased pages stay hidden. Change the status, or redirect instead, in config:

```php
'middleware' => [
    'status' => 403,
    'redirect' => 'home', // a route name or a URL; JSON requests get a 403 message
],
```

## Changing flags at runtime

With the `database` driver these write to the `feature_flags` table and clear the cache:

```php
Feature::enable('reports');                 // on; keeps existing rules
Feature::disable('reports');                // off for everyone (kill switch)
Feature::enableForEveryone('reports');      // on; clears users, percentage, environments
Feature::rollout('new-checkout', 25);       // 25% of signed-in users
Feature::enableFor('beta', $user, 7, 'qa@example.com');
Feature::disableFor('beta', $user);
Feature::environments('debug-toolbar', ['local', 'staging']);
Feature::describe('new-checkout', 'One-page checkout');
Feature::forget('dark-mode');               // delete the row; the config value applies again

Feature::find('new-checkout');              // Flag object: enabled, users, percentage, environments, source
Feature::all();                             // every flag, config and database merged
Feature::bucket('new-checkout', $user);     // this user's 0-99 bucket
```

The first write to a flag that exists only in config copies its config rules into the row, then applies the change.

Note that a flag with a user list and no percentage is only on for those users. Calling `enableFor()` on a flag that was on for everyone narrows it to those users. Removing the last user from such a flag with `disableFor()` (or `feature:off --user`) sets its percentage to 0, so it is on for nobody, not for everyone. In the same way, `enableFor()` with nobody to add (an empty query result, say) leaves a flag without a user list or percentage as it was, and `feature:on` refuses an empty `--user=`.

## Artisan commands

```bash
# On for everyone (keeps any existing rules)
php artisan feature:on reports

# On for everyone, clearing user, percentage and environment rules
php artisan feature:on reports --everyone

# Gradual rollout, extra testers, one environment, a note
php artisan feature:on new-checkout --percentage=25 --user=7 --user=qa@example.com --environment=production --description="One-page checkout"

# Off for everyone
php artisan feature:off new-checkout

# Remove a user from the list
php artisan feature:off beta --user=7

# Delete the database row, back to the config value
php artisan feature:off dark-mode --forget

# See everything
php artisan feature:list
php artisan feature:list --json
```

```text
+---------------+---------+------------+-------+--------------+----------+---------------+
| Name          | Status  | Percentage | Users | Environments | Source   | Description   |
+---------------+---------+------------+-------+--------------+----------+---------------+
| dark-mode     | on      | -          | -     | all          | config   |               |
| debug-bar     | partial | -          | -     | local        | config   | Debug toolbar |
| new-checkout  | partial | 25%        | -     | all          | database |               |
+---------------+---------+------------+-------+--------------+----------+---------------+
```

## Caching

All database flags are read with **one query** and stored under **one cache key** (`feature-flags`), for an hour by default. Every write made through this package clears the key, so changes show on the next request. Inside a request the flags are also kept in memory, and the manager is a scoped binding, so Octane and queue workers start each request or job fresh.

If you edit the table by hand, call `Feature::flushCache()` (or run `php artisan cache:clear`).

If the table does not exist yet (before `migrate`) or the database cannot be reached, database flags are treated as empty for that request instead of throwing. A warning is written to the log, and nothing is cached, so the next request reads the database again instead of serving an empty result for the whole TTL.

## Configuration

```php
return [
    'driver' => env('FEATURE_FLAGS_DRIVER', 'database'), // or "config" (read-only)
    'table' => 'feature_flags',
    'flags' => [/* see above */],
    'default' => false,          // answer for unknown flags
    'cache' => [
        'enabled' => env('FEATURE_FLAGS_CACHE', true),
        'store' => env('FEATURE_FLAGS_CACHE_STORE'), // null = default store
        'key' => 'feature-flags',
        'ttl' => 3600,
    ],
    'middleware' => [
        'status' => 404,
        'redirect' => null,
    ],
];
```

With the `config` driver nothing is read from or written to the database, and write methods throw `ReadOnlyFlags`.

## FAQ

### Is Laravel Feature Flags Lite free?

Yes. It is open source under the MIT License and installs from Packagist with `composer require asimcreative/laravel-feature-flags-lite`.

### Which Laravel and PHP versions are supported?

Laravel 12 and 13 on PHP 8.2 or newer, with no other dependencies. CI runs the tests on PHP 8.2, 8.3 and 8.4 with Laravel 12, on PHP 8.3 and 8.4 with Laravel 13, and once with the lowest allowed dependency versions.

### How is this different from Laravel Pennant?

Pennant stores a resolved value per user (scope) and is very flexible. This package stores *rules* (on/off, user list, percentage, environments) in one small table and evaluates them in PHP, with no row per user. It suits apps that want simple, inspectable toggles and gradual rollouts with almost no setup. Both use a facade called `Feature`; if you install both, import the class you mean.

### Do guests get percentage rollouts?

No. Guests have no stable id, so they only see a percentage flag at 100%. Use a plain on/off flag for guest-facing features, or pass your own identifier (a cookie value, say) as the user: `Feature::active('banner', $request->cookie('visitor_id'))`.

### Will users flip in and out while I raise the percentage?

No. A user's bucket never changes, and a user is in when their bucket is below the percentage. Going from 10 to 20 keeps everyone who already had it.

### Can I target by role or plan?

Keep the rules simple here and combine them in your code: `$user->isAdmin() || Feature::active('reports', $user)`.

### What about tests in my app?

Switch the driver to `config` in `phpunit.xml` (`FEATURE_FLAGS_DRIVER=config`) and set flags with `config(['feature-flags.flags.new-checkout' => true])`, or use the database driver with `RefreshDatabase` and call `Feature::enable()`.

## Testing

```bash
composer install
composer test
```

The tests cover the rules, bucket stability and distribution, user matching, writes, config overrides, both drivers, caching, the Blade directive, middleware and the artisan commands.

## Related

- [laravel-settings-db](https://github.com/asimcreative/laravel-settings-db): typed application settings stored in the database.

## Contributing

Issues and pull requests are welcome. Please include a test for any change in behaviour.

## License

Released under the [MIT License](LICENSE).

Built by [Asim Saleem](https://www.asimsaleem.dev).
