<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ActivityOverview\ReadModel\Overview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Domain\Activity;

final readonly class InMemoryOverview implements Overview
{
    public function __construct(private InMemoryActivities $activities, private InMemoryActivityEnds $ends)
    {
    }

    public function all(bool $withRoutes): array
    {
        $activities = $this->activities->all();
        usort($activities, static fn (Activity $a, Activity $b): int => $b->startedAt <=> $a->startedAt);

        return array_map(fn (Activity $a): OverviewRow => new OverviewRow(
            $a->id->asString(),
            $a->name->asString(),
            $a->sport->asString(),
            $a->startedAt,
            $a->durationSeconds,
            $a->distanceMeters,
            $a->elevationGainMeters,
            $this->ends->of($a->id),
            $withRoutes ? $this->routeOf($a) : null,
        ), $activities);
    }

    /** @return ?list<string> */
    private function routeOf(Activity $activity): ?array
    {
        return $activity->filePath === null ? [] : $this->ends->routeOf($activity->id)?->lines;
    }
}
