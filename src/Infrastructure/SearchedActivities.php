<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\Events;
use App\Domain\GarminActivityId;
use App\Domain\SearchDocument;
use DateTimeImmutable;

/**
 * The activities store, announcing each change to the platform's search service (personal-hub
 * `contract/search.md`): an activity added or updated sends its whole search document
 * (`activities.searchDocument.updated`), one removed sends `activities.searchDocument.deleted`.
 * The events go through the same `Events` as the change, so in its transaction (every change to
 * the store runs in one). Reading goes straight to the store it wraps.
 */
final readonly class SearchedActivities implements Activities
{
    public function __construct(private Activities $inner, private Events $events)
    {
    }

    public function nextId(DateTimeImmutable $startedAt): ActivityId
    {
        return $this->inner->nextId($startedAt);
    }

    public function add(Activity $activity): void
    {
        $this->inner->add($activity);
        $this->events->record('activities.searchDocument.updated', $activity->id, SearchDocument::of($activity));
    }

    public function update(Activity $activity): void
    {
        $this->inner->update($activity);
        $this->events->record('activities.searchDocument.updated', $activity->id, SearchDocument::of($activity));
    }

    public function get(ActivityId $id): ?Activity
    {
        return $this->inner->get($id);
    }

    public function byGarminId(GarminActivityId $id): ?Activity
    {
        return $this->inner->byGarminId($id);
    }

    public function startedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity
    {
        return $this->inner->startedNear($time, $withinSeconds);
    }

    public function garminStartedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity
    {
        return $this->inner->garminStartedNear($time, $withinSeconds);
    }

    public function all(): array
    {
        return $this->inner->all();
    }

    public function startedFrom(DateTimeImmutable $time): array
    {
        return $this->inner->startedFrom($time);
    }

    public function startedUntil(DateTimeImmutable $time, ?DateTimeImmutable $from = null, array $sports = []): array
    {
        return $this->inner->startedUntil($time, $from, $sports);
    }

    public function fromStravaExport(): array
    {
        return $this->inner->fromStravaExport();
    }

    public function remove(ActivityId $id): void
    {
        $this->inner->remove($id);
        $this->events->record('activities.searchDocument.deleted', $id, SearchDocument::deleted($id));
    }
}
