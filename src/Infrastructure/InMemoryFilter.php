<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Domain\Activity;

final class InMemoryFilter
{
    private function __construct()
    {
    }

    public static function matches(Activity $activity, ActivityFilter $filter): bool
    {
        return ($filter->from === null || $activity->startedAt >= $filter->from)
            && ($filter->to === null || $activity->startedAt < $filter->to)
            && ($filter->sport === null || $activity->sport->asString() === strtolower($filter->sport));
    }
}
