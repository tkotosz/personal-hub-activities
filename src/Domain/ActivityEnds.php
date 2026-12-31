<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Where each activity started and ended, its route between them and when it was over, read from its file once. */
interface ActivityEnds
{
    /**
     * The activities with a file that was not read for this yet, newest first. One read before the
     * time of its end was kept is among them, and keeps the rest until it is read again.
     *
     * @return list<ActivityId>
     */
    public function due(int $limit): array;

    /** @param ?TrackEnds $ends null when the activity has no positions */
    public function record(ActivityId $activity, ?TrackEnds $ends, Route $route, DateTimeImmutable $endedAt): void;

    public function of(ActivityId $activity): ?TrackEnds;
}
