<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A place the activity's name and description are kept the same as the hub's (Strava, Ride with
 * GPS). It renames its copy of the activity (Garmin uploads there by itself). How it finds the copy
 * when the hub knows no id there yet depends on the target: SearchedCopies looks for it by start
 * time and gives its id back; ListedCopies waits for MatchCopies to link it.
 */
interface TitleTarget
{
    /** A short name (`strava`, `ridewithgps`), stored with each pending push. */
    public function name(): string;

    /** Whether the activity goes to this target at all (Garmin uploads it there): a target is never
     * owed a push for, nor asked about, an activity it does not take. */
    public function takes(Activity $activity): bool;

    /**
     * @param ?string $description what to send with the activity's name; null leaves the target's alone
     * @param ?string $knownId the target's id of the activity, when the hub has it
     */
    public function push(Activity $activity, ?string $description, ?string $knownId = null): PushResult;
}
