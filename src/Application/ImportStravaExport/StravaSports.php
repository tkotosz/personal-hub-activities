<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport;

use App\Domain\Sport;

/**
 * The hub's sport (Garmin's names) for a Strava activity type, for an activity whose file does
 * not say it (GPX and TCX have no sport the hub can trust). A workout is indoor cardio; any other
 * type is `other`. The file of a virtual ride says only cycling: there Strava's type counts, or the
 * hub would take the roads of a game for places where the owner was.
 */
final class StravaSports
{
    private const string VIRTUAL_RIDE = 'Virtual Ride';
    private const array SPORTS = [
        'Ride' => 'cycling',
        self::VIRTUAL_RIDE => 'virtual_ride',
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
        if ($recorded !== null && $type !== self::VIRTUAL_RIDE) {
            return $recorded;
        }
        $key = self::SPORTS[$type] ?? null;

        return $key === null ? Sport::other() : Sport::fromTrusted($key);
    }
}
