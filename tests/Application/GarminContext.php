<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Tests\Fakes\FakeGarmin;
use App\Tests\TestActivity;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The owner's Garmin Connect account, as the scenarios set it up. */
final class GarminContext implements Context
{
    public function __construct(private readonly FakeGarmin $garmin)
    {
    }

    #[Given('Garmin has activity :garminId :name started :start')]
    public function garminHas(string $garminId, string $name, string $start): void
    {
        $this->garmin->has(TestActivity::listed($garminId, Times::of($start)->format('c'), $name));
    }

    #[Given('Garmin has :count activities')]
    public function garminHasMany(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $start = Times::of('2026-01-01 08:00')->modify(sprintf('+%d days', $i))->format('c');
            $this->garmin->has(TestActivity::listed((string) (1000 + $i), $start, 'Activity ' . $i));
        }
    }

    #[Given('Garmin has a manual activity :garminId :name started :start')]
    public function garminHasManual(string $garminId, string $name, string $start): void
    {
        $this->garmin->has(TestActivity::listed(
            $garminId,
            Times::of($start)->format('c'),
            $name,
            'training',
            manual: true,
        ));
    }

    #[Given('the owner renamed activity :garminId in Garmin Connect to :name')]
    public function renamedInGarmin(string $garminId, string $name): void
    {
        $this->garmin->rename($garminId, $name);
    }

    #[Given('the owner corrected the climbing of activity :garminId in Garmin Connect to :meters meters')]
    public function climbingCorrectedInGarmin(string $garminId, float $meters): void
    {
        $this->garmin->correctClimbing($garminId, $meters);
    }

    #[Given('Garmin lists activity :garminId as a :sport activity')]
    public function listedAs(string $garminId, string $sport): void
    {
        $this->garmin->callIt($garminId, $sport);
    }

    #[Given('the owner wrote the description :description for activity :garminId in Garmin Connect')]
    public function describedInGarmin(string $description, string $garminId): void
    {
        $this->garmin->describe($garminId, $description);
    }

    #[Given('the owner cleared the description of activity :garminId in Garmin Connect')]
    public function clearedInGarmin(string $garminId): void
    {
        $this->garmin->describe($garminId, null);
    }

    #[Given('Garmin cannot be read: :reason')]
    public function cannotBeRead(string $reason): void
    {
        $this->garmin->failsWith($reason);
    }

    #[Then('Garmin was asked for :count file')]
    #[Then('Garmin was asked for :count files')]
    public function askedForFiles(int $count): void
    {
        Assert::same($this->garmin->downloads, $count);
    }
}
