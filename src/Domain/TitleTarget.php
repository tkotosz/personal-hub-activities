<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A place the activity's name and description are kept the same as the hub's (Strava, Ride with
 * GPS). It finds its own copy of the activity by start time (Garmin uploads there by itself) and
 * renames it; it keeps nothing it read there.
 */
interface TitleTarget
{
    /** A short name (`strava`, `ridewithgps`), stored with each pending push. */
    public function name(): string;

    public function push(Activity $activity): PushOutcome;
}
