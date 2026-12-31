<?php

declare(strict_types=1);

namespace App\Application\PushTitles;

use App\Application\HubLines\HubLines;
use App\Application\PushTitles\Data\PushReport;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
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
 * dropped: a copy there under a new id is linked by the next match, which owes the name anew. An
 * activity renamed while its name was being sent stays owed: the target has the old name.
 *
 * Strava's description gets the hub's own lines too (HubLines); lines that changed since they were
 * sent owe a push of their own, before the pushes due are read.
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
        private HubLines $lines,
    ) {
    }

    public function run(DateTimeImmutable $now): PushReport
    {
        $this->lines->oweChanged($now);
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
            // worked out once: what is remembered below is what was sent
            $lines = $this->lines->linesFor($activity, $target->name());
            $result = $target->push(
                $activity,
                $this->lines->descriptionWith($activity, $lines),
                $this->externalIds->of($activity->id)[$target->name()] ?? null,
            );
            if ($result->externalId !== null) {
                // The target's copy, so the next rename goes straight to it, and the hub can link it.
                $this->externalIds->remember($activity->id, $target->name(), $result->externalId);
            }
            $outcome = $result->outcome;
            if ($outcome === PushOutcome::Gone) {
                $this->externalIds->forget($activity->id, $target->name());
                $this->settle($activity, $target->name(), $lines);
                $gone++;
                continue;
            }
            $tooLate = $now >= $activity->startedAt->modify(self::COPY_MAY_TURN_UP_WITHIN);
            if ($outcome === PushOutcome::NotThereYet && $tooLate) {
                // Not uploaded there, and it will not be any more: nothing to rename.
                $this->settle($activity, $target->name(), $lines);
                $givenUp++;
                continue;
            }
            if ($outcome === PushOutcome::Pushed && $this->renamedSince($activity)) {
                $pushed++;
                continue;
            }
            match ($outcome) {
                PushOutcome::Pushed => $this->settle($activity, $target->name(), $lines),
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

    /** Whether the activity's name or description changed after it was read for its push. */
    private function renamedSince(Activity $sent): bool
    {
        $now = $this->activities->get($sent->id);

        return $now !== null
            && !($now->name->equals($sent->name) && $now->description->equals($sent->description));
    }

    /** Nothing is owed any more, and the lines that were sent are not a change later. */
    private function settle(Activity $activity, string $target, ?string $lines): void
    {
        $this->pushes->done($activity->id, $target);
        $this->lines->settled($activity, $lines);
    }

    /** How long to wait before the given attempt: 15 minutes, doubling, at most 6 hours. */
    public static function wait(int $attempt): DateInterval
    {
        $minutes = min(15 * 2 ** max(0, $attempt - 1), 360);

        return new DateInterval('PT' . $minutes . 'M');
    }
}
