<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\RenewSiteRoutes\RenewSiteRoutes;
use App\Domain\Activity;
use App\Domain\ActivityWeathers;
use App\Domain\SummitVisits;
use App\Domain\TownVisits;
use DateTimeImmutable;

/**
 * What goes when an activity the hub knew as a real one was virtual: its summits, its towns and its weather, found
 * along a road where the owner was not, and its route on their site. Nothing is looked for again, as its sport says
 * so now. Run in the transaction that changes the sport.
 */
final readonly class TurnedOutVirtual
{
    public function __construct(
        private SummitVisits $summits,
        private TownVisits $towns,
        private ActivityWeathers $weathers,
        private RenewSiteRoutes $renewSiteRoutes,
    ) {
    }

    public function run(Activity $activity, DateTimeImmutable $now): void
    {
        $this->summits->forget($activity->id);
        $this->towns->forget($activity->id);
        $this->weathers->forget($activity->id);
        $this->renewSiteRoutes->run($now);
    }
}
