<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\ActivityId;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\RideWithGpsTarget;
use App\Tests\Fakes\StravaTarget;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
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
