<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ActivityOverview\ReadModel\Overview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\Track;

final readonly class InMemoryOverview implements Overview
{
    public function __construct(
        private InMemoryActivities $activities,
        private InMemoryActivityEnds $ends,
        private InMemorySiteActivities $siteActivities,
    ) {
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
            $withRoutes ? $this->route($a) : null,
            $this->siteActivities->isKeptOff($a->id),
            $a->filePath === null ? $a->endedAt(new Track([])) : $this->ends->endedAt($a->id),
        ), $activities);
    }

    public function routeOf(ActivityId $id): ?array
    {
        $activity = array_find($this->activities->all(), static fn (Activity $a): bool => $a->id->equals($id));

        return $activity === null ? null : $this->route($activity);
    }

    /** @return ?list<string> */
    private function route(Activity $activity): ?array
    {
        return $activity->filePath === null ? [] : $this->ends->routeOf($activity->id)?->lines;
    }
}
