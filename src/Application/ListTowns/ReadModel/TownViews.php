<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

/** Reads the towns the owner was in. */
interface TownViews
{
    /** @return list<TownVisitView> what an activity reached, in that order */
    public function ofActivity(string $activityId): array;

    /** @return list<TownCountryView> by country code */
    public function countries(): array;
}
