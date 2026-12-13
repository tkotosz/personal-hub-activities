<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport;

use App\Domain\Sport;

/**
 * The hub's sport (Garmin's names) for a Strava activity type, for an activity whose file does
 * not say it (GPX and TCX have no sport the hub can trust). A ride is a road ride, as most of the
 * owner's rides on Garmin are; a workout is indoor cardio; any other type is `other`.
 */
final class StravaSports
{
    private const array SPORTS = [
        'Ride' => 'road_biking',
        'Walk' => 'walking',
        'Hike' => 'hiking',
        'Run' => 'running',
        'Alpine Ski' => 'resort_skiing',
        'Workout' => 'indoor_cardio',
    ];

    private function __construct()
    {
    }

    public static function of(string $stravaType): Sport
    {
        $key = self::SPORTS[trim($stravaType)] ?? null;

        return $key === null ? Sport::other() : Sport::fromTrusted($key);
    }
}
