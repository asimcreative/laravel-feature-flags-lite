<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Exceptions;

use RuntimeException;

class ReadOnlyFlags extends RuntimeException
{
    public static function configDriver(string $name): self
    {
        return new self("Cannot change feature [{$name}]: the \"config\" driver is read-only. Edit config/feature-flags.php or switch to the \"database\" driver.");
    }
}
