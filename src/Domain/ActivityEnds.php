<?php

declare(strict_types=1);

namespace App\Domain;

/** Where each activity started and ended, and its route between them, read from its file once. */
interface ActivityEnds
{
    /**
     * The activities with a file that was not read for this yet, newest first. One read before the
     * routes were kept is among them, and keeps its ends until it is read again.
     *
     * @return list<ActivityId>
     */
    public function due(int $limit): array;

    /** @param ?TrackEnds $ends null when the activity has no positions */
    public function record(ActivityId $activity, ?TrackEnds $ends, Route $route): void;

    public function of(ActivityId $activity): ?TrackEnds;
}
