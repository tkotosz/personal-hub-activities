<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Which activities the owner keeps off the map of their site, and the routes of the others. */
interface SiteActivities
{
    public function isKeptOff(ActivityId $activity): bool;

    /** @return bool whether that changed anything */
    public function keepOff(ActivityId $activity, bool $isOff): bool;

    /**
     * The routes (Route) of the activities not kept off that ended at the given time or before. Those
     * whose end is not known yet, as their file was not read for it, and those without a line are left out.
     *
     * @param list<string> $sportsLeftOut Garmin's keys
     * @return iterable<list<string>> the lines of one activity at a time, in no particular order
     */
    public function routes(DateTimeImmutable $endedUntil, array $sportsLeftOut): iterable;
}
