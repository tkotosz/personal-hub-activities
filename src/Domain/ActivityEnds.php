<?php

declare(strict_types=1);

namespace App\Domain;

/** Where each activity started and ended, read from its file once. */
interface ActivityEnds
{
    /**
     * The activities with a file that was not read for this yet, newest first.
     *
     * @return list<ActivityId>
     */
    public function due(int $limit): array;

    /** @param ?TrackEnds $ends null when the activity has no positions */
    public function record(ActivityId $activity, ?TrackEnds $ends): void;

    public function of(ActivityId $activity): ?TrackEnds;
}
