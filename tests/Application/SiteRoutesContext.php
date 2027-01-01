<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ActivityOverview\ActivityOverview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Application\KeepActivityOffSite\KeepActivityOffSite;
use App\Application\ListActivities\ListActivities;
use App\Application\RenewSiteRoutes\RenewSiteRoutes;
use App\Application\ShowSiteRoutes\ShowSiteRoutes;
use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\Route;
use App\Domain\SiteLines;
use App\Domain\SiteRoutes;
use App\Domain\SiteRoutesStatus;
use App\Domain\Track;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryActivityEnds;
use App\Infrastructure\InMemoryEvents;
use App\Tests\Fakes\FrozenClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The routes on the owner's site (features/site_routes.feature). */
final class SiteRoutesContext implements Context
{
    public function __construct(
        private readonly SiteRoutes $siteRoutes,
        private readonly RenewSiteRoutes $renew,
        private readonly ShowSiteRoutes $show,
        private readonly KeepActivityOffSite $keepOff,
        private readonly ActivityOverview $overview,
        private readonly ListActivities $list,
        private readonly InMemoryActivities $activities,
        private readonly InMemoryActivityEnds $ends,
        private readonly InMemoryEvents $events,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the activity from the Strava export went through :places')]
    public function exportedWentThrough(string $places): void
    {
        $line = array_map(static function (string $place): array {
            [$latitude, $longitude] = explode(',', $place);

            return [(float) $latitude, (float) $longitude];
        }, explode('; ', $places));
        $activity = $this->exported();
        $route = new Route([EncodedLine::of($line)]);
        $this->ends->record($activity->id, null, $route, $activity->endedAt(new Track([])));
    }

    #[When('the owner shows their routes on the site')]
    public function shows(): void
    {
        $this->show->run(true, $this->clock->now());
    }

    #[When('the owner takes their routes off the site')]
    public function takesOff(): void
    {
        $this->show->run(false, $this->clock->now());
    }

    #[When('the night\'s work on the site is done')]
    public function renews(): void
    {
        $this->renew->run($this->clock->now());
    }

    #[When('the owner keeps activity :garminId off their site')]
    public function keepsOff(string $garminId): void
    {
        $this->keep(Find::activity($this->activities, $garminId)->id->asString(), true);
    }

    #[When('the owner puts activity :garminId back on their site')]
    public function putsBack(string $garminId): void
    {
        $this->keep(Find::activity($this->activities, $garminId)->id->asString(), false);
    }

    #[When('the owner keeps the activity from the Strava export off their site')]
    public function keepsExportedOff(): void
    {
        $this->keep($this->exported()->id->asString(), true);
    }

    #[When('the owner keeps an unknown activity off their site')]
    public function keepsUnknownOff(): void
    {
        $this->keep('01a26975-4fbd-754c-92e2-b9c344f9c8bd', true);
    }

    #[Then('the site shows no map')]
    public function showsNoMap(): void
    {
        Assert::null($this->siteRoutes->lines());
    }

    #[Then('the site shows an empty map')]
    public function showsEmptyMap(): void
    {
        Assert::same($this->siteRoutes->lines(), []);
    }

    #[Then('the site shows the lines :lines')]
    public function showsLines(string $lines): void
    {
        Assert::same(Places::ofRoute($this->siteRoutes->lines() ?? [], SiteLines::DECIMALS), $lines);
    }

    #[Then('the site\'s lines are in the order of their text')]
    public function inOrderOfText(): void
    {
        $lines = $this->siteRoutes->lines() ?? [];
        $sorted = $lines;
        sort($sorted, SORT_STRING);
        Assert::same($lines, $sorted);
    }

    #[Then('the owner sees that their routes are not shown')]
    public function ownerSeesNone(): void
    {
        Assert::eq($this->siteRoutes->status(), new SiteRoutesStatus(false, 0, null));
    }

    #[Then('the owner sees that :count route is shown, renewed at :time')]
    #[Then('the owner sees that :count routes are shown, renewed at :time')]
    public function ownerSees(int $count, string $time): void
    {
        Assert::eq($this->siteRoutes->status(), new SiteRoutesStatus(true, $count, Times::of($time)));
    }

    #[Then('activity :garminId is marked as kept off the site')]
    public function isKeptOff(string $garminId): void
    {
        Assert::same($this->marks($garminId), [true, true]);
    }

    #[Then('activity :garminId is not marked as kept off the site')]
    public function isNotKeptOff(string $garminId): void
    {
        Assert::same($this->marks($garminId), [false, false]);
    }

    #[Then('the hub announced :type once')]
    public function announcedOnce(string $type): void
    {
        Assert::count(array_keys(array_column($this->events->recorded, 'type'), $type, true), 1);
    }

    private function keep(string $id, bool $isOff): void
    {
        $this->lastResult->value = $this->keepOff->run($id, $isOff, $this->clock->now());
    }

    private function exported(): Activity
    {
        $exported = $this->activities->fromStravaExport();
        Assert::count($exported, 1);

        return $exported[0];
    }

    /** @return list<?bool> by itself, and among all of them */
    private function marks(string $garminId): array
    {
        $id = Find::activity($this->activities, $garminId)->id->asString();
        $row = array_find($this->overview->run(false), static fn (OverviewRow $row): bool => $row->id === $id);

        return [$this->list->one($id)?->isOffSite, $row?->isOffSite];
    }
}
