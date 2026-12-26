<?php

declare(strict_types=1);

namespace App\Application\ActivityOverview\ReadModel;

interface Overview
{
    /**
     * @param bool $withRoutes the routes are most of the data, so they are read only when needed
     * @return list<OverviewRow> every activity, by start time, newest first
     */
    public function all(bool $withRoutes): array;
}
