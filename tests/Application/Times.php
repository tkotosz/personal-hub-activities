<?php

declare(strict_types=1);

namespace App\Tests\Application;

use DateTimeImmutable;
use DateTimeZone;

/** Times as the features write them ("2026-12-12 12:00"), in UTC. */
final class Times
{
    private function __construct()
    {
    }

    public static function of(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }
}
