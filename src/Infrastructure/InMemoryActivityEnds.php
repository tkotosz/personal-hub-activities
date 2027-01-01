<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\ActivityEnds;
use App\Domain\ActivityId;
use App\Domain\Route;
use App\Domain\TrackEnds;
use DateTimeImmutable;

final class InMemoryActivityEnds implements ActivityEnds
{
    /** @var array<string, ?TrackEnds> by activity id */
    private array $ends = [];
    /** @var array<string, Route> by activity id */
    private array $routes = [];
    /** @var array<string, DateTimeImmutable> by activity id */
    private array $endedAt = [];

    public function __construct(private readonly InMemoryActivities $activities)
    {
    }

    public function due(int $limit): array
    {
        $due = array_filter($this->activities->all(), fn (Activity $a): bool => $a->filePath !== null
            && !isset($this->endedAt[$a->id->asString()]));
        usort($due, static fn (Activity $a, Activity $b): int => $b->startedAt <=> $a->startedAt);

        return array_map(static fn (Activity $a): ActivityId => $a->id, array_slice($due, 0, $limit));
    }

    public function record(ActivityId $activity, ?TrackEnds $ends, Route $route, DateTimeImmutable $endedAt): void
    {
        $this->ends[$activity->asString()] = $ends;
        $this->routes[$activity->asString()] = $route;
        $this->endedAt[$activity->asString()] = $endedAt;
    }

    public function of(ActivityId $activity): ?TrackEnds
    {
        return $this->ends[$activity->asString()] ?? null;
    }

    /** Null when the activity's file was not read for it yet. */
    public function routeOf(ActivityId $activity): ?Route
    {
        return $this->routes[$activity->asString()] ?? null;
    }

    /** Null when the activity's file was not read for it yet. */
    public function endedAt(ActivityId $activity): ?DateTimeImmutable
    {
        return $this->endedAt[$activity->asString()] ?? null;
    }

    /** Leaves the activity as one read before the time of its end was kept: with its ends and its route only. */
    public function forgetEndedAt(ActivityId $activity): void
    {
        unset($this->endedAt[$activity->asString()]);
    }
}
