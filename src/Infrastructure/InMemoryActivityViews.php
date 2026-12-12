<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityPage;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListActivities\ReadModel\ActivityViews;
use App\Domain\Activity;

/** The read model from the in-memory store, as DbalActivityViews from the tables. */
final readonly class InMemoryActivityViews implements ActivityViews
{
    public function __construct(private InMemoryActivities $activities)
    {
    }

    public function page(ActivityFilter $filter, int $first, ?string $afterId): ActivityPage
    {
        $matching = array_values(array_filter(
            $this->activities->all(),
            static fn (Activity $a): bool => InMemoryFilter::matches($a, $filter),
        ));
        $after = $afterId === null ? $matching : array_values(array_filter(
            $matching,
            static fn (Activity $a): bool => strcmp($a->id->asString(), $afterId) < 0,
        ));

        return new ActivityPage(
            array_map(Views::of(...), array_slice($after, 0, $first)),
            count($after) > $first,
            count($matching),
        );
    }

    public function one(string $id): ?ActivityView
    {
        foreach ($this->activities->all() as $activity) {
            if ($activity->id->asString() === strtolower($id)) {
                return Views::of($activity);
            }
        }

        return null;
    }
}
