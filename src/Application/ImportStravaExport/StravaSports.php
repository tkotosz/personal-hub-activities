<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport;

use App\Domain\Sport;

use function Safe\preg_replace;

/**
 * The hub's sport (Garmin's names) for a Strava activity type, for an activity whose file does
 * not say it (GPX and TCX have no sport the hub can trust). A workout is indoor cardio; any other
 * type is `other`. The file of a virtual ride or run often says only cycling or running: for whatever
 * Strava calls virtual its type counts, or the hub would take the roads of a game for places where the
 * owner was.
 */
final class StravaSports
{
    private const string VIRTUAL = '/^virtual/i';
    private const array SPORTS = [
        'Ride' => 'cycling',
        'Walk' => 'walking',
        'Hike' => 'hiking',
        'Run' => 'running',
        'Alpine Ski' => 'resort_skiing',
        'Workout' => 'indoor_cardio',
    ];

    private function __construct()
    {
    }

    /** @param ?Sport $recorded what the file says */
    public static function of(string $stravaType, ?Sport $recorded): Sport
    {
        $type = trim($stravaType);
        $kind = preg_replace(self::VIRTUAL, '', $type);
        if ($kind !== $type) {
            return Sport::virtual($kind);
        }
        if ($recorded !== null) {
            return $recorded;
        }
        $key = self::SPORTS[$type] ?? null;

        return $key === null ? Sport::other() : Sport::fromTrusted($key);
    }
}
