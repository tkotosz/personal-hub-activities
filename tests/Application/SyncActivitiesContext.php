<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SyncActivities\Data\SyncReport;
use App\Application\SyncActivities\SyncActivities;
use App\Domain\SyncStatus;
use App\Tests\Fakes\FrozenClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The SyncActivities use case (features/sync_activities.feature). */
final class SyncActivitiesContext implements Context
{
    public function __construct(
        private readonly SyncActivities $sync,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the hub has synced with Garmin')]
    #[When('the hub syncs with Garmin')]
    public function syncs(): void
    {
        $this->lastResult->value = $this->sync->run($this->clock->now());
    }

    #[Then('the sync stopped with :reason')]
    public function stoppedWith(string $reason): void
    {
        Assert::isInstanceOf($this->lastResult->value, SyncReport::class);
        Assert::same($this->lastResult->value->error, $reason);
    }

    #[Then('the sync carries on with the rest shortly')]
    public function carriesOn(): void
    {
        Assert::isInstanceOf($this->lastResult->value, SyncReport::class);
        Assert::true($this->lastResult->value->catchUp());
    }

    #[Then('the sync waits for the next hourly run')]
    public function waits(): void
    {
        Assert::isInstanceOf($this->lastResult->value, SyncReport::class);
        Assert::false($this->lastResult->value->catchUp());
    }

    #[Then('the last sync is reported as stopped with :reason')]
    public function reportedAs(string $reason, SyncStatus $status): void
    {
        Assert::same($status->last()['error'] ?? null, $reason);
    }
}
