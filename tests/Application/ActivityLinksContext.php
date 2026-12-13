<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\BackfillStravaIds\BackfillStravaIds;
use App\Application\BackfillStravaIds\Data\BackfillReport;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListActivities\ReadModel\ActivityViews;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\RideWithGpsTarget;
use App\Tests\Fakes\StravaTarget;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The activities' ids elsewhere (features/activity_links.feature). */
final class ActivityLinksContext implements Context
{
    public function __construct(
        private readonly ActivityViews $views,
        private readonly InMemoryActivities $activities,
        private readonly StravaTarget $strava,
        private readonly RideWithGpsTarget $rideWithGps,
        private readonly BackfillStravaIds $backfill,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('Strava\'s copy of activity :garminId is :stravaId and Ride with GPS\'s is :tripId')]
    public function copiesAre(string $garminId, string $stravaId, string $tripId): void
    {
        $id = Find::activity($this->activities, $garminId)->id->asString();
        $this->strava->copies[$id] = $stravaId;
        $this->rideWithGps->copies[$id] = $tripId;
    }

    #[When('the Strava ids are taken from :path')]
    public function backfill(string $path): void
    {
        $this->lastResult->value = $this->backfill->run($path);
    }

    #[Then('activity :garminId\'s Strava id is :stravaId')]
    public function stravaId(string $garminId, string $stravaId): void
    {
        Assert::same($this->view($garminId)->stravaId, $stravaId);
    }

    #[Then('activity :garminId\'s Ride with GPS id is :tripId')]
    public function rideWithGpsId(string $garminId, string $tripId): void
    {
        Assert::same($this->view($garminId)->rideWithGpsId, $tripId);
    }

    #[Then('activity :garminId has no Ride with GPS id')]
    public function noRideWithGpsId(string $garminId): void
    {
        Assert::null($this->view($garminId)->rideWithGpsId);
    }

    #[Then('Strava was sent activity :garminId with its id :stravaId')]
    public function stravaGotId(string $garminId, string $stravaId): void
    {
        Assert::same(
            $this->strava->knownIds[Find::activity($this->activities, $garminId)->id->asString()] ?? null,
            $stravaId,
        );
    }

    #[Then('Ride with GPS was sent activity :garminId with its id :tripId')]
    public function rideWithGpsGotId(string $garminId, string $tripId): void
    {
        Assert::same(
            $this->rideWithGps->knownIds[Find::activity($this->activities, $garminId)->id->asString()] ?? null,
            $tripId,
        );
    }

    #[Then('the backfill remembered :remembered, knew :known already, and found no activity for :unmatched line')]
    public function backfilled(int $remembered, int $known, int $unmatched): void
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, BackfillReport::class);
        Assert::same(
            [$report->remembered, $report->alreadyKnown, $report->unmatched],
            [$remembered, $known, $unmatched],
        );
    }

    private function view(string $garminId): ActivityView
    {
        $view = $this->views->one(Find::activity($this->activities, $garminId)->id->asString());
        Assert::notNull($view);

        return $view;
    }
}
