<?php

declare(strict_types=1);

namespace App\Domain;

/** The towns of every activity that was looked up. */
final readonly class TownHistory
{
    /** @param array<string, list<ReachedTown>> $towns by activity id, in the order it went into them */
    public function __construct(private array $towns)
    {
    }

    /**
     * Whether each of these was looked up. Only when all activities until some time were, is it known which towns
     * were new then.
     *
     * @param list<ActivityId> $activities
     */
    public function hasAll(array $activities): bool
    {
        return array_all($activities, fn (ActivityId $id): bool => isset($this->towns[$id->asString()]));
    }

    /** @return list<ReachedTown> */
    public function of(ActivityId $activity): array
    {
        return $this->towns[$activity->asString()] ?? [];
    }

    /**
     * How many different towns these reached together.
     *
     * @param list<ActivityId> $activities
     */
    public function countOf(array $activities): int
    {
        $towns = [];
        foreach ($activities as $activity) {
            foreach ($this->of($activity) as $town) {
                $towns[$town->id] = true;
            }
        }

        return count($towns);
    }
}
