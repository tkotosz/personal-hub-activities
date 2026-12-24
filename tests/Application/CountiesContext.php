<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListTowns\CountiesAround;
use App\Application\ListTowns\ReadModel\CountyView;
use App\Application\RefreshCounties\RefreshCounties;
use App\Application\RefreshTowns\Data\TownsReport;
use App\Domain\Counties;
use App\Domain\County;
use App\Tests\Fakes\FakeCountySource;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestTown;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The map's counties, their refresh and which are drawn (features/refresh_counties.feature). */
final class CountiesContext implements Context
{
    private ?TownsReport $report = null;

    public function __construct(
        private readonly FakeCountySource $map,
        private readonly Counties $counties,
        private readonly RefreshCounties $refresh,
        private readonly CountiesAround $around,
        private readonly FrozenClock $clock,
    ) {
    }

    #[Given('the map has the county :name from :south to :north')]
    public function hasCounty(string $name, float $south, float $north): void
    {
        $shape = TestTown::of($name, $south, $north, 18.0, 20.0)->shape;
        $this->map->counties['HU'][] = County::fromTrusted('relation/' . crc32($name), $name, $shape);
    }

    #[Given('the map has no time for counties')]
    public function isBusy(): void
    {
        $this->map->busy = true;
    }

    #[When('the map loses its counties')]
    public function losesAll(): void
    {
        $this->map->counties = [];
    }

    #[When('the counties are refreshed')]
    public function refresh(): void
    {
        $this->report = $this->refresh->run($this->clock->now());
    }

    #[Then('the map was asked for the counties of :countries')]
    public function askedFor(string $countries): void
    {
        Assert::same(implode(', ', $this->map->asked), $countries);
    }

    #[Then('the counties are worth another try soon')]
    public function worthAnotherTry(): void
    {
        Assert::true($this->report?->busy);
    }

    #[Then('the hub knows :count counties')]
    public function knows(int $count): void
    {
        Assert::count($this->counties->of('HU'), $count);
    }

    #[Then('no county is drawn')]
    public function drawsNone(): void
    {
        Assert::same($this->around->run(), []);
    }

    #[Then('the county :name is drawn')]
    public function draws(string $name): void
    {
        Assert::same(array_map(static fn (CountyView $c): string => $c->name, $this->around->run()), [$name]);
    }
}
