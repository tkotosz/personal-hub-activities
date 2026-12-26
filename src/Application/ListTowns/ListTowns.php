<?php

declare(strict_types=1);

namespace App\Application\ListTowns;

use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Application\ListTowns\ReadModel\TownVisitView;

/** Shows the towns an activity reached, and what the hub knows of the map's towns. */
final readonly class ListTowns
{
    public function __construct(private TownViews $views)
    {
    }

    /** @return list<TownVisitView> */
    public function ofActivity(string $activityId): array
    {
        return $this->views->ofActivity($activityId);
    }

    /** @return list<TownCountryView> */
    public function countries(): array
    {
        return $this->views->countries();
    }
}
