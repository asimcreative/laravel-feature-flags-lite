<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Driver
    |--------------------------------------------------------------------------
    |
    | "database": flags in the config below are defaults, and rows in the
    | feature_flags table override them. Artisan commands and Feature::enable()
    | write to the table, so flags can change without a deploy.
    |
    | "config": only the flags below are used. Nothing is written, and write
    | methods throw an exception. Handy for small apps and for tests.
    |
    */

    'driver' => env('FEATURE_FLAGS_DRIVER', 'database'),

    'table' => 'feature_flags',

    /*
    |--------------------------------------------------------------------------
    | Flags
    |--------------------------------------------------------------------------
    |
    | A flag is either a boolean or an array with any of these keys:
    |
    |   enabled       master switch; false turns the flag off for everyone
    |   users         user ids (or emails) that always get the flag
    |   percentage    0-100: share of signed-in users that get the flag,
    |                 picked by a stable hash so each user keeps their answer
    |   environments  only active in these app environments
    |   description   shown by "php artisan feature:list"
    |
    */

    'flags' => [
        // 'new-checkout' => [
        //     'enabled' => true,
        //     'percentage' => 25,
        //     'users' => [1, 'qa@example.com'],
        //     'description' => 'One-page checkout with COD and JazzCash',
        // ],
        // 'debug-toolbar' => ['environments' => ['local', 'staging']],
        // 'dark-mode' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Unknown flags
    |--------------------------------------------------------------------------
    |
    | The answer for a flag that is neither in the config nor in the table.
    |
    */

    'default' => false,

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | Database flags are read with one query and cached under one key. Every
    | write through this package clears the key. Set "store" to null for the
    | default cache store.
    |
    */

    'cache' => [
        'enabled' => env('FEATURE_FLAGS_CACHE', true),
        'store' => env('FEATURE_FLAGS_CACHE_STORE'),
        'key' => 'feature-flags',
        'ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Middleware
    |--------------------------------------------------------------------------
    |
    | What the "feature:" route middleware does when a flag is off: abort
    | with this HTTP status, or redirect to a URL or named route instead.
    |
    */

    'middleware' => [
        'status' => 404,
        'redirect' => null,
    ],

];
