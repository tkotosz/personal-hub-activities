<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ExternalIds;
use App\Domain\TitleTarget;
use DateTimeImmutable;

/**
 * The activities a title target takes that have no id there yet: what MatchCopies tries to link,
 * and, counted, what the `activities_unlinked` gauge shows (one rule for both, so they agree).
 */
final readonly class UnlinkedActivities
{
    public function __construct(
        private Activities $activities,
        private ExternalIds $externalIds,
        private TitleTargets $targets,
    ) {
    }

    /** @return list<Activity> newest first */
    public function on(TitleTarget $target): array
    {
        $held = $this->externalIds->onTarget($target->name());

        return array_values(array_filter(
            $this->activities->all(),
            static fn (Activity $a): bool => !isset($held[$a->id->asString()]) && $target->takes($a),
        ));
    }

    /** @return array<string, int> target name => how many of its unlinked activities started before $before */
    public function countsStartedBefore(DateTimeImmutable $before): array
    {
        $counts = [];
        foreach ($this->targets->all() as $target) {
            $counts[$target->name()] = count(array_filter(
                $this->on($target),
                static fn (Activity $a): bool => $a->startedAt < $before,
            ));
        }

        return $counts;
    }
}
