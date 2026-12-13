<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The ids an activity has elsewhere (Strava's activity id, Ride with GPS's trip id), so the hub can
 * link to them and rename them without searching. Garmin's id is the activity's own
 * (Activity::$garminId). An id is a reference to the owner's activity there, not data from it.
 */
interface ExternalIds
{
    public const string STRAVA = 'strava';
    public const string RIDEWITHGPS = 'ridewithgps';

    /** @return array<string, string> target name => id there */
    public function of(ActivityId $activity): array;

    /** Keeps (or replaces) the activity's id at the target. */
    public function remember(ActivityId $activity, string $target, string $externalId): void;
}
