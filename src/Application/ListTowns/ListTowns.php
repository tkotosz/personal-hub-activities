<?php

declare(strict_types=1);

namespace App\Application\ListTowns;

use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Application\ListTowns\ReadModel\TownVisitView;

/** Shows the towns the owner was in, and what the hub knows of the map's towns. */
final readonly class ListTowns
{
    public function __construct(private TownViews $views)
    {
    }

    /** @return list<TownView> the collected ones */
    public function all(): array
    {
        return $this->views->all();
    }

    /** @return list<TownView> those whose border was crossed, but that no activity reached */
    public function passed(): array
    {
        return $this->views->passed();
    }

    /** Null: no activity went inside its border. */
    public function one(string $townId): ?TownView
    {
        return $this->views->one($townId);
    }

    /** @return list<TownVisitView> */
    public function ofActivity(string $activityId): array
    {
        return $this->views->ofActivity($activityId);
    }

    /** @return list<TownVisitView> */
    public function toTown(string $townId): array
    {
        return $this->views->toTown($townId);
    }

    /** @return list<TownCountryView> */
    public function countries(): array
    {
        return $this->views->countries();
    }
}
