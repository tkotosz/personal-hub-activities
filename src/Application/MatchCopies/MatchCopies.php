<?php

declare(strict_types=1);

namespace App\Application\MatchCopies;

use App\Application\MatchCopies\Data\MatchReport;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\CopyPairs;
use App\Domain\ExternalIds;
use App\Domain\ListedCopy;
use App\Domain\ListingOutcome;
use App\Domain\TitlePushes;
use App\Domain\Transaction;

/**
 * Links the copies on the listed title targets (Ride with GPS) to the hub's activities: the target's
 * whole list is read, and its copies no activity holds are paired with the activities it takes that
 * have no id there, by start time (CopyPairs: within ten minutes of each other, closest first, one
 * to one). Each new link owes the activity's name to that target, so the hub's name and description
 * land there whatever the copy was called.
 *
 * Ten minutes: a trip on Ride with GPS departs up to about five minutes after Garmin's start
 * (281 s the most seen), and no two of the owner's activities start within twenty minutes of each
 * other (1,387 s the least seen; both measured 2026-12-14). A list that could not be read whole
 * links nothing: a copy missing from it says nothing.
 */
final readonly class MatchCopies
{
    public const int MATCH_SECONDS = 600;

    public function __construct(
        private TitleTargets $targets,
        private Activities $activities,
        private ExternalIds $externalIds,
        private TitlePushes $pushes,
        private Transaction $transaction,
    ) {
    }

    public function run(): MatchReport
    {
        $linked = $failed = 0;
        foreach ($this->targets->listed() as $target) {
            $listing = $target->copies();
            if ($listing->outcome !== ListingOutcome::Complete) {
                $failed += $listing->outcome === ListingOutcome::Failed ? 1 : 0;
                continue;
            }
            $held = $this->externalIds->onTarget($target->name());
            $heldIds = array_flip($held);
            $unlinked = array_values(array_filter(
                $this->activities->all(),
                static fn (Activity $a): bool => !isset($held[$a->id->asString()]) && $target->takes($a),
            ));
            $free = array_values(array_filter(
                $listing->copies,
                static fn (ListedCopy $c): bool => !isset($heldIds[$c->externalId]),
            ));
            foreach (CopyPairs::closestFirst($unlinked, $free, self::MATCH_SECONDS) as [$activity, $copy]) {
                $this->transaction->run(function () use ($activity, $copy, $target): void {
                    $this->externalIds->remember($activity->id, $target->name(), $copy->externalId);
                    $this->pushes->owe($activity->id, $target->name());
                });
                $linked++;
            }
        }

        return new MatchReport($linked, $failed);
    }
}
