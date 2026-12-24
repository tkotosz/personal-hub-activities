<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\ActivityEnds;
use App\Domain\ActivityId;
use App\Domain\TrackEnds;

final class InMemoryActivityEnds implements ActivityEnds
{
    /** @var array<string, ?TrackEnds> by activity id */
    private array $read = [];

    public function __construct(private readonly InMemoryActivities $activities)
    {
    }

    public function due(int $limit): array
    {
        $due = array_filter($this->activities->all(), fn (Activity $a): bool => $a->filePath !== null
            && !array_key_exists($a->id->asString(), $this->read));
        usort($due, static fn (Activity $a, Activity $b): int => $b->startedAt <=> $a->startedAt);

        return array_map(static fn (Activity $a): ActivityId => $a->id, array_slice($due, 0, $limit));
    }

    public function record(ActivityId $activity, ?TrackEnds $ends): void
    {
        $this->read[$activity->asString()] = $ends;
    }

    public function of(ActivityId $activity): ?TrackEnds
    {
        return $this->read[$activity->asString()] ?? null;
    }
}
