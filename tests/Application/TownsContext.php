<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RefreshTowns\Data\TownsReport;
use App\Application\RefreshTowns\RefreshTowns;
use App\Domain\Towns;
use App\Tests\Fakes\FakeTownSource;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestTown;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/**
 * The map's towns and the RefreshTowns use case (features/refresh_towns.feature). Each town reaches
 * from the longitude 19.0 to 19.1.
 */
final class TownsContext implements Context
{
    public function __construct(
        private readonly FakeTownSource $map,
        private readonly Towns $towns,
        private readonly RefreshTowns $refresh,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the map has the town :name from :south to :north')]
    public function hasTown(string $name, float $south, float $north): void
    {
        $this->map->has('HU', TestTown::of($name, $south, $north, 19.0, 19.1));
    }

    #[Given('the map has the Austrian town :name from :south to :north')]
    public function hasAustrianTown(string $name, float $south, float $north): void
    {
        $this->map->has('AT', TestTown::of($name, $south, $north, 19.0, 19.1));
    }

    #[When('the map loses the town :name')]
    public function loses(string $name): void
    {
        $this->map->drops('HU', $name);
    }

    #[Given('the map has no time for towns')]
    public function isBusy(): void
    {
        $this->map->busy = true;
    }

    #[When('the map\'s list of towns breaks off')]
    public function breaksOff(): void
    {
        $this->map->breaksOff = true;
    }

    #[When('the towns are refreshed')]
    public function refresh(): void
    {
        $this->lastResult->value = $this->refresh->run($this->clock->now());
    }

    #[Then('the map was asked for the towns of :countries')]
    public function askedFor(string $countries): void
    {
        Assert::same(implode(', ', $this->map->asked), $countries);
    }

    #[Then('the hub knows :first towns of :country and :second of :other')]
    public function knows(int $first, string $country, int $second, string $other): void
    {
        Assert::same([$this->towns->countOf($country), $this->towns->countOf($other)], [$first, $second]);
    }

    #[Then('the towns are worth another try soon')]
    public function worthAnotherTry(): void
    {
        Assert::true($this->report()->busy);
    }

    #[Then('the refresh of the towns stopped early')]
    public function stoppedEarly(): void
    {
        Assert::notNull($this->report()->error);
    }

    private function report(): TownsReport
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, TownsReport::class);

        return $report;
    }
}
