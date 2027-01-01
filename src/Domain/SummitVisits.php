<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Which summits each activity reached, and which activities were checked for them. */
interface SummitVisits
{
    /**
     * The activities still to be checked, newest first: with a file, not virtual nor of the
     * given sports, and never checked, or checked before a peak in their area was added or moved.
     *
     * @param list<string> $sportsLeftOut
     * @return list<ActivityId>
     */
    public function due(array $sportsLeftOut, int $limit): array;

    /**
     * What a check found, in place of what an earlier one did. A visit to a peak the map no longer
     * has stays.
     *
     * @param ?Area $area where the activity was; null when it has no positions
     * @param list<SummitVisit> $visits
     */
    public function record(ActivityId $activity, ?Area $area, array $visits, DateTimeImmutable $now): void;

    /** Nothing of it counts, and it was not checked: also a visit to a peak the map no longer has goes. */
    public function forget(ActivityId $activity): void;

    /** @return ?list<SummitVisit> in the order they were reached; null when it was not checked yet */
    public function of(ActivityId $activity): ?array;

    /** Whether any activity reached the peak before then. */
    public function reachedBefore(string $peakId, DateTimeImmutable $at): bool;

    /**
     * How many different peaks activities of these sports reached that started between the two times,
     * both included.
     *
     * @param non-empty-list<string> $sports
     */
    public function countReached(array $sports, DateTimeImmutable $from, DateTimeImmutable $to): int;
}
