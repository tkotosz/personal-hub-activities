<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\ActivityId;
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
     * is owed a push.
     */
    public function oweAllExcept(TitlePushes $pushes, ActivityId $activity, string $exceptTarget): void
    {
        foreach ($this->targets as $target) {
            if ($target->name() !== $exceptTarget) {
                $pushes->owe($activity, $target->name());
            }
        }
    }

    /** The activity's name or description changed: every target is owed a push. */
    public function oweAll(TitlePushes $pushes, ActivityId $activity): void
    {
        foreach ($this->targets as $target) {
            $pushes->owe($activity, $target->name());
        }
    }
}
