<?php

declare(strict_types=1);

namespace App\Application\PushTitles;

use App\Application\PushTitles\Data\PushReport;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\ExternalIds;
use App\Domain\PushOutcome;
use App\Domain\TitlePushes;
use DateInterval;
use DateTimeImmutable;

/**
 * Sends the names and descriptions owed to the title targets, to the copy whose id the hub knows,
 * and keeps the id a target gives back (ExternalIds). A push that could not go out (the
 * target's copy is not there yet, or the target failed) is tried again later, waiting longer each
 * time: 15 minutes, then doubling, at most 6 hours apart. A copy still not there a day after the
 * activity started never will be (the activity was not uploaded there): that push is dropped. A
 * push owed to a target that does not take the activity (owed before the target said so) is
 * dropped without asking. A copy gone from the target (deleted there) is forgotten, and its push
 * dropped: a copy there under a new id is linked by the next match, which owes the name anew.
 */
final readonly class PushTitles
{
    public const int BATCH = 50;

    /** How long after an activity's start its copy on a target may still turn up. */
    public const string COPY_MAY_TURN_UP_WITHIN = '+1 day';

    public function __construct(
        private TitlePushes $pushes,
        private Activities $activities,
        private TitleTargets $targets,
        private ExternalIds $externalIds,
    ) {
    }

    public function run(DateTimeImmutable $now): PushReport
    {
        $pushed = $notThereYet = $givenUp = $gone = $failed = 0;
        foreach ($this->pushes->due($now, self::BATCH) as $due) {
            $activity = $this->activities->get($due->activity);
            $target = $this->targets->find($due->target);
            if ($activity === null || $target === null || !$target->takes($activity)) {
                // The activity is gone, the target is no longer configured, or it does not take
                // this activity: nothing to send.
                $this->pushes->done($due->activity, $due->target);
                continue;
            }
            $result = $target->push($activity, $this->externalIds->of($activity->id)[$target->name()] ?? null);
            if ($result->externalId !== null) {
                // The target's copy, so the next rename goes straight to it, and the hub can link it.
                $this->externalIds->remember($activity->id, $target->name(), $result->externalId);
            }
            $outcome = $result->outcome;
            if ($outcome === PushOutcome::Gone) {
                $this->externalIds->forget($activity->id, $target->name());
                $this->pushes->done($due->activity, $due->target);
                $gone++;
                continue;
            }
            $tooLate = $now >= $activity->startedAt->modify(self::COPY_MAY_TURN_UP_WITHIN);
            if ($outcome === PushOutcome::NotThereYet && $tooLate) {
                // Not uploaded there, and it will not be any more: nothing to rename.
                $this->pushes->done($due->activity, $due->target);
                $givenUp++;
                continue;
            }
            match ($outcome) {
                PushOutcome::Pushed => $this->pushes->done($due->activity, $due->target),
                PushOutcome::NotThereYet, PushOutcome::Failed, PushOutcome::NotConnected => $this->pushes->retryAfter(
                    $due->activity,
                    $due->target,
                    $now->add(self::wait($due->attempts + 1)),
                    $outcome->value,
                ),
            };
            $pushed += $outcome === PushOutcome::Pushed ? 1 : 0;
            $notThereYet += $outcome === PushOutcome::NotThereYet ? 1 : 0;
            $failed += in_array($outcome, [PushOutcome::Failed, PushOutcome::NotConnected], true) ? 1 : 0;
        }

        return new PushReport($pushed, $notThereYet, $givenUp, $gone, $failed);
    }

    /** How long to wait before the given attempt: 15 minutes, doubling, at most 6 hours. */
    public static function wait(int $attempt): DateInterval
    {
        $minutes = min(15 * 2 ** max(0, $attempt - 1), 360);

        return new DateInterval('PT' . $minutes . 'M');
    }
}
