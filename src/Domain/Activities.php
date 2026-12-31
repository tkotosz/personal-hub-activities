<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The store of activities (the write side). */
interface Activities
{
    /** A new id, made from the activity's start time so ids sort as activities happened. */
    public function nextId(DateTimeImmutable $startedAt): ActivityId;

    /**
     * Keeps a new activity. One already kept under the same Garmin id is a conflict, never a
     * replace.
     *
     * @throws ActivityAlreadyExists
     * @throws RuntimeException when the store cannot be reached
     */
    public function add(Activity $activity): void;

    /** Writes the changes of a kept activity (its name and description, what was seen on Garmin). */
    public function update(Activity $activity): void;

    public function get(ActivityId $id): ?Activity;

    public function byGarminId(GarminActivityId $id): ?Activity;

    /** An activity that started within the given seconds of the given time, the closest first. */
    public function startedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity;

    /** The activity Garmin has that started within the given seconds of the given time, the closest first. */
    public function garminStartedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity;

    /** @return list<Activity> every activity, newest first */
    public function all(): array;

    /** @return list<Activity> the activities that started at the given time or later, newest first */
    public function startedFrom(DateTimeImmutable $time): array;

    /**
     * Those that started until then, itself included.
     *
     * @param ?DateTimeImmutable $from leaves out those that started before; null: none
     * @param list<string> $sports Garmin's keys; empty: every sport
     * @return list<ActivityId>
     */
    public function startedUntil(DateTimeImmutable $time, ?DateTimeImmutable $from = null, array $sports = []): array;

    /** @return list<Activity> the activities that came from a Strava export, oldest first */
    public function fromStravaExport(): array;

    /** Takes an activity out for good (a duplicate merged into another one). */
    public function remove(ActivityId $id): void;
}
