<?php

declare(strict_types=1);

namespace App\Application\ActivityOverview;

use App\Application\ActivityOverview\ReadModel\Overview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Domain\ActivityId;

/** Every activity at once, with only what a list, its filters and a map need: they work on the device. */
final readonly class ActivityOverview
{
    public function __construct(private Overview $overview)
    {
    }

    /** @return list<OverviewRow> newest first */
    public function run(bool $withRoutes): array
    {
        return $this->overview->all($withRoutes);
    }

    /** @return ?list<string> the route of one activity: null while its file was not read, empty without positions */
    public function routeOf(ActivityId $id): ?array
    {
        return $this->overview->routeOf($id);
    }
}
