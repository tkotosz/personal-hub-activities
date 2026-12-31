<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Domain\Activity;
use App\Domain\PlaceHistory;

/** A line (or a few that belong together) the hub adds below the owner's description on Strava. */
interface HubLine
{
    /**
     * The activity's line, or lines with a line break between them; null when it has none. It must
     * not change by itself: a changed line of a recent activity is sent again.
     *
     * @param PlaceHistory $places with every activity until this one
     */
    public function of(Activity $activity, PlaceHistory $places): ?string;

    /** Whether a line of a description read back (a Strava export) is one of these. */
    public function recognizes(string $line): bool;
}
