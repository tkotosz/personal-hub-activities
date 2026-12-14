<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\MatchCopies\MatchCopies;
use App\Domain\ExternalIds;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\RideWithGpsTarget;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\When;

/** Ride with GPS's trips, and the MatchCopies use case (features/match_copies.feature). */
final class MatchCopiesContext implements Context
{
    public function __construct(
        private readonly MatchCopies $match,
        private readonly RideWithGpsTarget $rideWithGps,
        private readonly ExternalIds $externalIds,
        private readonly InMemoryActivities $activities,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('Ride with GPS has trip :tripId departed :time')]
    public function hasTrip(string $tripId, string $time): void
    {
        $this->rideWithGps->trips[$tripId] = Times::of($time);
    }

    #[Given('activity :garminId is linked to Ride with GPS trip :tripId')]
    public function linked(string $garminId, string $tripId): void
    {
        $activity = Find::activity($this->activities, $garminId);
        $this->rideWithGps->trips[$tripId] ??= $activity->startedAt;
        $this->externalIds->remember($activity->id, ExternalIds::RIDEWITHGPS, $tripId);
    }

    #[Given('Ride with GPS no longer has trip :tripId')]
    public function tripGone(string $tripId): void
    {
        unset($this->rideWithGps->trips[$tripId]);
    }

    #[Given('Ride with GPS\'s trip list cannot be read whole')]
    public function listFails(): void
    {
        $this->rideWithGps->failing = true;
    }

    #[When('the trips are matched')]
    public function match(): void
    {
        $this->lastResult->value = $this->match->run();
    }
}
