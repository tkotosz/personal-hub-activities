<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Activity;
use App\Domain\ListedCopies;
use App\Domain\SearchedCopies;
use App\Domain\TitlePushes;
use App\Domain\TitleTarget;

/** The title targets configured for this hub (none until their adapters exist). */
final readonly class TitleTargets
{
    /** The name of the Strava target (StravaApi::name()). */
    public const string STRAVA = 'strava';

    /** @param iterable<TitleTarget> $targets */
    public function __construct(private iterable $targets)
    {
    }

    /** @return list<TitleTarget> */
    public function all(): array
    {
        $all = [];
        foreach ($this->targets as $target) {
            $all[] = $target;
        }

        return $all;
    }

    /** @return list<SearchedCopies> the targets that find one activity's copy by its start time */
    public function searched(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (TitleTarget $t): bool => $t instanceof SearchedCopies,
        ));
    }

    /** @return list<ListedCopies> the targets whose copies are matched from their whole list */
    public function listed(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (TitleTarget $t): bool => $t instanceof ListedCopies,
        ));
    }

    public function find(string $name): ?TitleTarget
    {
        foreach ($this->targets as $target) {
            if ($target->name() === $name) {
                return $target;
            }
        }

        return null;
    }

    /**
     * The activity took a name a target already has (a Strava export's name): every other target
     * that takes the activity is owed a push.
     */
    public function oweAllExcept(TitlePushes $pushes, Activity $activity, string $exceptTarget): void
    {
        foreach ($this->targets as $target) {
            if ($target->name() !== $exceptTarget && $target->takes($activity)) {
                $pushes->owe($activity->id, $target->name());
            }
        }
    }

    /** The activity's name or description changed: every target that takes it is owed a push. */
    public function oweAll(TitlePushes $pushes, Activity $activity): void
    {
        foreach ($this->targets as $target) {
            if ($target->takes($activity)) {
                $pushes->owe($activity->id, $target->name());
            }
        }
    }
}
