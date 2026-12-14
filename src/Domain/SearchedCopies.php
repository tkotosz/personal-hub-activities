<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A title target that finds one activity's copy by its start time (Strava: its list takes a time
 * window): when renaming with no id known, and for links (FindLinks).
 */
interface SearchedCopies extends TitleTarget
{
    /** Looks for the target's copy of the activity by its start time, the same way a push does,
     * without changing anything there: for a link. */
    public function locate(Activity $activity): LocateResult;
}
