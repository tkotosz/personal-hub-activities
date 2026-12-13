<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\BackfillStravaIds\BackfillStravaIds;
use App\Application\BackfillStravaIds\Data\BackfillReport;
use App\Application\FindLinks\FindLinks;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListActivities\ReadModel\ActivityViews;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\FrozenClock;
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
        private readonly FindLinks $findLinks,
        private readonly FrozenClock $clock,
    ) {
    }

    #[Given('Strava\'s copy of activity :garminId is :stravaId')]
    public function stravaCopyIs(string $garminId, string $stravaId): void
    {
        $this->strava->copies[Find::activity($this->activities, $garminId)->id->asString()] = $stravaId;
    }

    #[Given('Strava is down')]
    public function stravaIsDown(): void
    {
        $this->strava->failing = true;
    }

    #[Given('Ride with GPS is not connected')]
    public function rideWithGpsNotConnected(): void
    {
        $this->rideWithGps->connected = false;
    }

    #[When('the links are looked up')]
    public function lookUp(): void
    {
        $this->lastResult->value = $this->findLinks->run($this->clock->now());
    }

    #[When('the links are looked up, :limit at most')]
    public function lookUpAtMost(int $limit): void
    {
        $this->lastResult->value = $this->findLinks->run($this->clock->now(), $limit);
    }

    #[Then('Strava was asked about activity :garminId :count time(s)')]
    public function stravaAsked(string $garminId, int $count): void
    {
        $id = Find::activity($this->activities, $garminId)->id->asString();
        Assert::same($this->strava->lookups[$id] ?? 0, $count);
    }

    #[Then('Ride with GPS was asked about activity :garminId :count time(s)')]
    public function rideWithGpsAsked(string $garminId, int $count): void
    {
        $id = Find::activity($this->activities, $garminId)->id->asString();
        Assert::same($this->rideWithGps->lookups[$id] ?? 0, $count);
    }

    #[Then('nothing was renamed on Strava or Ride with GPS')]
    public function nothingRenamed(): void
    {
        Assert::same($this->strava->names, []);
        Assert::same($this->rideWithGps->names, []);
    }

    #[Then('activity :garminId has no Strava id')]
    public function noStravaId(string $garminId): void
    {
        Assert::null($this->view($garminId)->stravaId);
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
