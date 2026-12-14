<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\PushTitles\PushTitles;
use App\Domain\PendingPush;
use App\Domain\PushOutcome;
use App\Domain\TitlePushes;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\FrozenClock;
use App\Tests\Fakes\RideWithGpsTarget;
use App\Tests\Fakes\StravaTarget;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** Names owed to Strava and Ride with GPS, and the PushTitles use case (features/push_titles.feature). */
final class TitlePushesContext implements Context
{
    public function __construct(
        private readonly TitlePushes $pushes,
        private readonly PushTitles $push,
        private readonly StravaTarget $strava,
        private readonly RideWithGpsTarget $rideWithGps,
        private readonly FrozenClock $clock,
        private readonly InMemoryActivities $activities,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Then('activity :garminId\'s name is owed to Strava and Ride with GPS')]
    public function owedToBoth(string $garminId): void
    {
        Assert::same($this->owed($garminId), ['ridewithgps', 'strava']);
    }

    #[Then('activity :garminId\'s name is owed to Ride with GPS only')]
    public function owedToRideWithGpsOnly(string $garminId): void
    {
        Assert::same($this->owed($garminId), ['ridewithgps']);
    }

    #[Given('activity :garminId\'s name was owed to Strava and Ride with GPS')]
    public function wasOwedToBoth(string $garminId): void
    {
        $id = Find::activity($this->activities, $garminId)->id;
        $this->pushes->owe($id, 'strava');
        $this->pushes->owe($id, 'ridewithgps');
    }

    #[Then('activity :garminId\'s name is owed to Strava only')]
    public function owedToStravaOnly(string $garminId): void
    {
        Assert::same($this->owed($garminId), ['strava']);
    }

    #[Then('activity :garminId\'s name is still owed to Strava')]
    public function stillOwedToStrava(string $garminId): void
    {
        Assert::same($this->owed($garminId), ['strava']);
    }

    #[Then('activity :garminId\'s name is owed nowhere')]
    public function owedNowhere(string $garminId): void
    {
        Assert::same($this->owed($garminId), []);
    }

    #[Given('Strava does not have the activity yet')]
    public function stravaLacksIt(): void
    {
        $this->strava->answer = PushOutcome::NotThereYet;
    }

    #[Given('the owner has not connected Strava')]
    public function stravaIsNotConnected(): void
    {
        $this->strava->answer = PushOutcome::NotConnected;
    }

    #[Given('the owner connected Strava')]
    public function stravaIsConnected(): void
    {
        $this->strava->answer = PushOutcome::Pushed;
    }

    #[Given('Strava has the activity now')]
    public function stravaHasIt(): void
    {
        $this->strava->answer = PushOutcome::Pushed;
    }

    #[When('the names owed are sent')]
    public function send(): void
    {
        $this->lastResult->value = $this->push->run($this->clock->now());
    }

    #[When('it is :minutes minutes later and the names owed are sent')]
    public function later(int $minutes): void
    {
        $this->clock->setTo($this->clock->now()->modify("+$minutes minutes"));
        $this->send();
    }

    #[When('it is :hours hours later and the names owed are sent')]
    public function hoursLater(int $hours): void
    {
        $this->clock->setTo($this->clock->now()->modify("+$hours hours"));
        $this->send();
    }

    #[Then('Strava has activity :garminId named :name')]
    public function stravaHas(string $garminId, string $name): void
    {
        Assert::same($this->strava->names[Find::activity($this->activities, $garminId)->id->asString()] ?? null, $name);
    }

    #[Then('Strava has not been sent activity :garminId')]
    public function stravaNotSent(string $garminId): void
    {
        Assert::keyNotExists($this->strava->names, Find::activity($this->activities, $garminId)->id->asString());
    }

    #[Then('Ride with GPS has activity :garminId named :name')]
    public function rideWithGpsHas(string $garminId, string $name): void
    {
        Assert::same(
            $this->rideWithGps->names[Find::activity($this->activities, $garminId)->id->asString()] ?? null,
            $name,
        );
    }

    #[Then('Ride with GPS has not been sent activity :garminId')]
    public function rideWithGpsNotSent(string $garminId): void
    {
        Assert::keyNotExists($this->rideWithGps->names, Find::activity($this->activities, $garminId)->id->asString());
    }

    /** @return list<string> the targets still owed the activity's name, sorted */
    private function owed(string $garminId): array
    {
        $targets = array_map(
            static fn (PendingPush $p): string => $p->target,
            $this->pushes->pendingFor(Find::activity($this->activities, $garminId)->id),
        );
        sort($targets);

        return $targets;
    }
}
