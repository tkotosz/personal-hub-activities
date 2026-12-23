<?php

declare(strict_types=1);

namespace App\Application\ListSummits;

use App\Application\ListSummits\ReadModel\PeakCountryView;
use App\Application\ListSummits\ReadModel\SummitView;
use App\Application\ListSummits\ReadModel\SummitViews;
use App\Application\ListSummits\ReadModel\SummitVisitView;

/** Shows the summits the owner reached, and what the hub knows of the map's peaks. */
final readonly class ListSummits
{
    public function __construct(private SummitViews $views)
    {
    }

    /** @return list<SummitView> */
    public function all(): array
    {
        return $this->views->all();
    }

    /** @return list<SummitVisitView> */
    public function ofActivity(string $activityId): array
    {
        return $this->views->ofActivity($activityId);
    }

    /** @return list<SummitVisitView> */
    public function toSummit(string $summitId): array
    {
        return $this->views->toSummit($summitId);
    }

    /** @return list<PeakCountryView> */
    public function countries(): array
    {
        return $this->views->countries();
    }

    /** @return list<string> */
    public function withoutPeaksAround(): array
    {
        return $this->views->withoutPeaksAround();
    }
}
