<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Garmin could not be read: no key yet, a key Garmin refuses, or Garmin is down. */
final class GarminUnavailable extends RuntimeException
{
    public static function noKey(): self
    {
        return new self('No Garmin Personal API key is set.');
    }
}
