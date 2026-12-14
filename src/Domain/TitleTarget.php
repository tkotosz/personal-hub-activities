<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A place the activity's name and description are kept the same as the hub's (Strava, Ride with
 * GPS). It renames its copy of the activity: the one with the id the hub already knows for it, or
 * else the one found by start time (Garmin uploads there by itself), whose id it gives back.
 */
interface TitleTarget
{
    /** A short name (`strava`, `ridewithgps`), stored with each pending push. */
    public function name(): string;

    /** Whether the activity goes to this target at all (Garmin uploads it there): a target is never
     * owed a push for, nor asked about, an activity it does not take. */
    public function takes(Activity $activity): bool;

    /** @param ?string $knownId the target's id of the activity, when the hub has it */
    public function push(Activity $activity, ?string $knownId = null): PushResult;

    /** Looks for the target's copy of the activity by its start time, the same way a push does,
     * without changing anything there: for a link. */
    public function locate(Activity $activity): LocateResult;
}
