<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\ActivityId;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use App\Domain\Area;
use App\Domain\Peaks;
use App\Domain\Sky;
use App\Domain\SummitVisit;
use App\Domain\SummitVisits;
use App\Domain\Town;
use App\Domain\Towns;
use App\Domain\TownVisit;
use App\Domain\TownVisits;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\FrozenClock;
use App\Tests\Fakes\RideWithGpsTarget;
use App\Tests\Fakes\StravaTarget;
use App\Tests\TestPeak;
use App\Tests\TestTown;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The lines the hub adds on Strava (features/hub_lines.feature). */
final class HubLinesContext implements Context
{
    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly ActivityWeathers $weathers,
        private readonly SummitVisits $visits,
        private readonly Peaks $peaks,
        private readonly TownVisits $townVisits,
        private readonly Towns $towns,
        private readonly FrozenClock $clock,
        private readonly StravaTarget $strava,
        private readonly RideWithGpsTarget $rideWithGps,
    ) {
    }

    #[Given('activity :garminId had :temperature °C')]
    public function had(string $garminId, float $temperature): void
    {
        $this->hadFrom($garminId, $temperature, $temperature);
    }

    /** It felt 3 °C colder, with a wind of 13 km/h from the northwest and gusts of 30. */
    #[Given('activity :garminId had from :lowest °C to :highest °C')]
    public function hadFrom(string $garminId, float $lowest, float $highest): void
    {
        $average = ($lowest + $highest) / 2;
        $this->weathers->record(
            $this->idOf($garminId),
            new ActivityWeather($average, $lowest, $highest, $average - 3, 3.6, 8.3, 325),
        );
    }

    #[Given('activity :garminId had :temperature °C under a :sky sky by :time')]
    public function hadSky(string $garminId, float $temperature, string $sky, string $time): void
    {
        $this->weathers->record($this->idOf($garminId), new ActivityWeather(
            $temperature,
            $temperature,
            $temperature,
            $temperature - 3,
            3.6,
            8.3,
            325,
            Sky::from($sky),
            $time === 'day',
        ));
    }

    #[Given('activity :garminId reached the summits:')]
    public function reached(string $garminId, TableNode $summits): void
    {
        $activity = Find::activity($this->activities, $garminId);
        $peaks = $visits = [];
        foreach ($summits->getHash() as $i => $row) {
            $height = $row['height'] === '' ? null : (int) $row['height'];
            $peaks[] = $peak = TestPeak::of($row['name'], 47.5 + $i / 100, 19.0, $height);
            $visits[] = new SummitVisit($peak, $activity->startedAt->modify(sprintf('+%d minutes', $i + 10)), 5.0);
        }
        $this->peaks->refresh('HU', $peaks, $this->clock->now());
        $this->visits->record($activity->id, new Area(47.4, 47.6, 18.9, 19.1), $visits, $this->clock->now());
    }

    #[Given('activity :garminId reached no summits')]
    public function reachedNone(string $garminId): void
    {
        $this->visits->record($this->idOf($garminId), null, [], $this->clock->now());
    }

    /** Ten minutes from one town to the next. */
    #[Given('activity :garminId was in the towns :names')]
    public function wasIn(string $garminId, string $names): void
    {
        $activity = Find::activity($this->activities, $garminId);
        $towns = array_map(
            static fn (string $name): Town => TestTown::of($name, 47.5, 47.6, 19.0, 19.1),
            explode(', ', $names),
        );
        $visits = [];
        foreach ($towns as $i => $town) {
            $at = $activity->startedAt->modify(sprintf('+%d minutes', $i * 10));
            $visits[] = new TownVisit($town->id, $town->name, $at, $at);
        }
        $this->towns->refresh('HU', $towns, $this->clock->now());
        $this->townVisits->record($activity->id, new Area(47.4, 47.6, 18.9, 19.1), $visits, $this->clock->now());
    }

    #[Then('activity :garminId is described as:')]
    public function isDescribedAs(string $garminId, PyStringNode $description): void
    {
        $activity = Find::activity($this->activities, $garminId);
        Assert::same($activity->description->asString(), $description->getRaw());
    }

    #[When('activity :garminId\'s weather turns out to be unknown')]
    public function unknown(string $garminId): void
    {
        $this->weathers->record($this->idOf($garminId), null);
    }

    #[Then('Strava has activity :garminId described as:')]
    public function describedAs(string $garminId, PyStringNode $description): void
    {
        Assert::same($this->strava->descriptions[$this->idOf($garminId)->asString()] ?? null, $description->getRaw());
    }

    #[Then('Strava has an empty description for activity :garminId')]
    public function describedAsNothing(string $garminId): void
    {
        Assert::same($this->strava->descriptions[$this->idOf($garminId)->asString()] ?? null, '');
    }

    #[Then('Strava\'s description of activity :garminId was left alone')]
    public function leftAlone(string $garminId): void
    {
        Assert::keyNotExists($this->strava->descriptions, $this->idOf($garminId)->asString());
    }

    #[Then('Strava was sent activity :garminId once')]
    public function sentOnce(string $garminId): void
    {
        Assert::same($this->strava->pushes[$this->idOf($garminId)->asString()] ?? 0, 1);
    }

    #[Then('Ride with GPS has activity :garminId described as :description')]
    public function rideWithGpsHas(string $garminId, string $description): void
    {
        Assert::same($this->rideWithGps->descriptions[$this->idOf($garminId)->asString()] ?? null, $description);
    }

    private function idOf(string $garminId): ActivityId
    {
        return Find::activity($this->activities, $garminId)->id;
    }
}
