<?php

declare(strict_types=1);

namespace App\Application\ResendName;

use App\Application\RenameActivity\Error\ActivityNotFound;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\InvalidValue;
use App\Domain\TitlePushes;
use App\Domain\Transaction;

/**
 * The owner sends an activity's name (and description) again, though the hub counts it as sent: it
 * was changed on Strava or Ride with GPS since, which the hub does not see. The activity itself
 * stays as it is, so nothing is announced.
 */
final readonly class ResendName
{
    public function __construct(
        private Activities $activities,
        private TitlePushes $pushes,
        private TitleTargets $targets,
        private Transaction $transaction,
    ) {
    }

    public function run(string $activityId): Activity|ActivityNotFound
    {
        $id = ActivityId::from($activityId);
        $activity = $id instanceof InvalidValue ? null : $this->activities->get($id);
        if ($activity === null) {
            return new ActivityNotFound($activityId);
        }
        $this->transaction->run(fn () => $this->targets->oweAll($this->pushes, $activity));

        return $activity;
    }
}
