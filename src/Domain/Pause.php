<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A pause in a recording: two points one after the other that are far apart. The owner may have gone
 * any way between them, so no line joins them.
 */
final readonly class Pause
{
    /** Two points this far apart in both distance and time are a pause. */
    private const float METERS = 200.0;
    private const int SECONDS = 120;
    /** No line is longer than this, however quickly the next point came. */
    public const float LONGEST_LINE_METERS = 1000.0;

    private function __construct()
    {
    }

    public static function isBetween(
        Position $from,
        DateTimeImmutable $fromTime,
        Position $to,
        DateTimeImmutable $toTime,
    ): bool {
        $meters = $from->metersTo($to);
        $seconds = $toTime->getTimestamp() - $fromTime->getTimestamp();

        return $meters > self::METERS && ($meters > self::LONGEST_LINE_METERS || $seconds > self::SECONDS);
    }
}
