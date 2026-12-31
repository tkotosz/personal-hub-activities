<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityAlreadyExists;
use App\Domain\ActivityId;
use App\Domain\ActivitySource;
use App\Domain\GarminActivityId;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\Uid\UuidV7;

/** The store in memory: for the application tests, and the read models' in-memory adapters. */
final class InMemoryActivities implements Activities
{
    /** @var array<string, Activity> by id */
    private array $activities = [];

    public function nextId(DateTimeImmutable $startedAt): ActivityId
    {
        return ActivityId::fromStored(UuidV7::generate($startedAt));
    }

    public function add(Activity $activity): void
    {
        if ($activity->garminId !== null && $this->byGarminId($activity->garminId) !== null) {
            throw ActivityAlreadyExists::withGarminId($activity->garminId);
        }
        $this->activities[$activity->id->asString()] = $activity;
    }

    public function update(Activity $activity): void
    {
        if (!isset($this->activities[$activity->id->asString()])) {
            throw new RuntimeException('No such activity to update: ' . $activity->id->asString());
        }
        $this->activities[$activity->id->asString()] = $activity;
    }

    public function get(ActivityId $id): ?Activity
    {
        return $this->activities[$id->asString()] ?? null;
    }

    public function byGarminId(GarminActivityId $id): ?Activity
    {
        foreach ($this->activities as $activity) {
            if ($activity->garminId !== null && $activity->garminId->equals($id)) {
                return $activity;
            }
        }

        return null;
    }

    public function startedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity
    {
        return $this->closest($time, $withinSeconds, false);
    }

    public function garminStartedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity
    {
        return $this->closest($time, $withinSeconds, true);
    }

    public function startedFrom(DateTimeImmutable $time): array
    {
        return array_values(array_filter($this->all(), static fn (Activity $a): bool => $a->startedAt >= $time));
    }

    public function startedUntil(DateTimeImmutable $time, ?DateTimeImmutable $from = null, array $sports = []): array
    {
        return array_values(array_map(static fn (Activity $a): ActivityId => $a->id, array_filter(
            $this->all(),
            static fn (Activity $a): bool => $a->startedAt <= $time && ($from === null || $a->startedAt >= $from)
                && ($sports === [] || in_array($a->sport->asString(), $sports, true)),
        )));
    }

    public function fromStravaExport(): array
    {
        return array_values(array_reverse(array_filter(
            $this->all(),
            static fn (Activity $a): bool => $a->source === ActivitySource::StravaExport,
        )));
    }

    public function remove(ActivityId $id): void
    {
        unset($this->activities[$id->asString()]);
    }

    private function closest(DateTimeImmutable $time, int $withinSeconds, bool $garminOnly): ?Activity
    {
        $best = null;
        $bestDistance = PHP_INT_MAX;
        foreach ($this->activities as $activity) {
            if ($garminOnly && $activity->garminId === null) {
                continue;
            }
            $distance = abs($activity->startedAt->getTimestamp() - $time->getTimestamp());
            if ($distance <= $withinSeconds && $distance < $bestDistance) {
                $best = $activity;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /** Newest first (ids sort by start time). */
    public function all(): array
    {
        $all = $this->activities;
        krsort($all);

        return array_values($all);
    }
}
