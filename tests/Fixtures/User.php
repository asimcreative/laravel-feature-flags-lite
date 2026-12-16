<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Tests\Fixtures;

use AsimCreative\FeatureFlags\Concerns\HasFeatures;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasFeatures;

    public $timestamps = false;

    protected $guarded = [];
}
