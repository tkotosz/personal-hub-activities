<?php

declare(strict_types=1);

namespace App\Application\ActivityOverview\ReadModel;

use App\Domain\ActivityId;

interface Overview
{
    /**
     * @param bool $withRoutes the routes are most of the data, so they are read only when needed
     * @return list<OverviewRow> every activity, by start time, newest first
     */
    public function all(bool $withRoutes): array;

    /** @return ?list<string> the route of one of them, as in `OverviewRow`; null too when there is no such activity */
    public function routeOf(ActivityId $id): ?array;
}
