<?php

declare(strict_types=1);

namespace App\Application\KeepActivityOffSite;

use App\Application\RenameActivity\Error\ActivityNotFound;
use App\Application\RenewSiteRoutes\RenewSiteRoutes;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\Events;
use App\Domain\InvalidValue;
use App\Domain\SiteActivities;
use App\Domain\Transaction;
use DateTimeImmutable;

/**
 * The owner keeps an activity off the map of their site, or puts it back: its route goes or comes in
 * the same moment. The activity itself stays as it is, so nothing is sent to Strava or Ride with GPS.
 */
final readonly class KeepActivityOffSite
{
    public function __construct(
        private Activities $activities,
        private SiteActivities $siteActivities,
        private RenewSiteRoutes $renew,
        private Events $events,
        private Transaction $transaction,
    ) {
    }

    public function run(string $activityId, bool $isOff, DateTimeImmutable $now): Activity|ActivityNotFound
    {
        $id = ActivityId::from($activityId);
        $activity = $id instanceof InvalidValue ? null : $this->activities->get($id);
        if ($activity === null) {
            return new ActivityNotFound($activityId);
        }
        $this->transaction->run(function () use ($activity, $isOff, $now): void {
            if (!$this->siteActivities->keepOff($activity->id, $isOff)) {
                return;
            }
            $this->events->record(
                $isOff ? 'activities.activity.keptOffSite' : 'activities.activity.putBackOnSite',
                $activity->id,
                ['id' => $activity->id->asString()],
            );
            $this->renew->run($now);
        });

        return $activity;
    }
}
