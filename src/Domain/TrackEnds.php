<?php

declare(strict_types=1);

namespace App\Domain;

/** Where an activity started and where it ended. */
final readonly class TrackEnds
{
    public function __construct(public Position $start, public Position $end)
    {
    }

    /** The first and the last recorded place; null when the track has no positions. */
    public static function of(Track $track): ?self
    {
        $start = self::firstOf($track->points);
        $end = self::firstOf(array_reverse($track->points));

        return $start === null || $end === null ? null : new self($start, $end);
    }

    /** @param list<TrackPoint> $points */
    private static function firstOf(array $points): ?Position
    {
        foreach ($points as $point) {
            if ($point->latitude === null || $point->longitude === null) {
                continue;
            }
            $position = Position::from($point->latitude, $point->longitude);
            if ($position instanceof Position) {
                return $position;
            }
        }

        return null;
    }
}
