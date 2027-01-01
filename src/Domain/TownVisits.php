<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Which towns each activity went into and which of them it reached, and which activities were checked. */
interface TownVisits
{
    /**
     * The activities still to be checked, newest first: with a file, not virtual nor of the
     * given sports, and never checked, or checked before a town in their area was added, or its border or
     * center changed.
     *
     * @param list<string> $sportsLeftOut
     * @return list<ActivityId>
     */
    public function due(array $sportsLeftOut, int $limit): array;

    /**
     * Whether every activity that started by then, with a file, not virtual nor of the given
     * sports, was checked at least once: only then is it known which towns were new to an activity.
     *
     * @param list<string> $sportsLeftOut
     */
    public function checkedUntil(DateTimeImmutable $at, array $sportsLeftOut): bool;

    /**
     * What a check found, in place of what an earlier one did. A visit to a town the map no longer
     * has stays.
     *
     * @param ?Area $area where the activity was; null when it has no positions
     * @param list<TownVisit> $visits
     */
    public function record(ActivityId $activity, ?Area $area, array $visits, DateTimeImmutable $now): void;

    /** Nothing of it counts, and it was not checked: also a visit to a town the map no longer has goes. */
    public function forget(ActivityId $activity): void;

    /** @return ?list<TownVisit> in the order they were entered; null when it was not checked yet */
    public function of(ActivityId $activity): ?array;

    /** Whether any activity reached the town before then. */
    public function reachedBefore(string $townId, DateTimeImmutable $at): bool;

    /**
     * How many different towns activities of these sports reached that started between the two
     * times, both included.
     *
     * @param non-empty-list<string> $sports
     */
    public function countReached(array $sports, DateTimeImmutable $from, DateTimeImmutable $to): int;
}
