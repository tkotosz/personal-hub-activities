<?php

declare(strict_types=1);

namespace App\Domain;

/** The summits and towns of every activity that was looked up. */
final readonly class PlaceHistory
{
    /** @param array<string, PlacesReached> $activities by activity id */
    public function __construct(private array $activities)
    {
    }

    /**
     * Whether each of these was looked up. Only when all activities until some time were, is it known which places
     * were new then.
     *
     * @param list<ActivityId> $activities
     */
    public function hasAll(array $activities): bool
    {
        return array_all($activities, fn (ActivityId $id): bool => isset($this->activities[$id->asString()]));
    }

    public function of(ActivityId $activity): PlacesReached
    {
        return $this->activities[$activity->asString()] ?? new PlacesReached([], []);
    }

    /**
     * How many different summits these reached together.
     *
     * @param list<ActivityId> $activities
     */
    public function countSummits(array $activities): int
    {
        $summits = [];
        foreach ($activities as $activity) {
            foreach ($this->of($activity)->summits as $summit) {
                $summits[$summit->id] = true;
            }
        }

        return count($summits);
    }

    /**
     * How many different towns these reached together.
     *
     * @param list<ActivityId> $activities
     */
    public function countTowns(array $activities): int
    {
        $towns = [];
        foreach ($activities as $activity) {
            foreach ($this->of($activity)->towns as $town) {
                $towns[$town->id] = true;
            }
        }

        return count($towns);
    }
}
