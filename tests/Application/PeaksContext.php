<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RefreshPeaks\Data\PeaksReport;
use App\Application\RefreshPeaks\RefreshPeaks;
use App\Domain\Peaks;
use App\Tests\Fakes\FakePeakSource;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestPeak;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The map's peaks and the RefreshPeaks use case (features/refresh_peaks.feature). */
final class PeaksContext implements Context
{
    public function __construct(
        private readonly FakePeakSource $map,
        private readonly Peaks $peaks,
        private readonly RefreshPeaks $refresh,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the map has the peak :name of :meters meters at :latitude, :longitude')]
    public function hasPeakOf(string $name, int $meters, float $latitude, float $longitude): void
    {
        $this->map->has('HU', TestPeak::of($name, $latitude, $longitude, $meters));
    }

    #[Given('the map has the peak :name at :latitude, :longitude')]
    public function hasPeak(string $name, float $latitude, float $longitude): void
    {
        $this->map->has('HU', TestPeak::of($name, $latitude, $longitude));
    }

    #[Given('the map has the Austrian peak :name at :latitude, :longitude')]
    public function hasAustrianPeak(string $name, float $latitude, float $longitude): void
    {
        $this->map->has('AT', TestPeak::of($name, $latitude, $longitude));
    }

    #[When('the map loses the peak :name')]
    public function loses(string $name): void
    {
        $this->map->drops('HU', $name);
    }

    #[Given('the map is busy')]
    public function isBusy(): void
    {
        $this->map->busy = true;
    }

    #[When('the map answers again')]
    public function answersAgain(): void
    {
        $this->map->busy = false;
    }

    #[When('it is :days days later')]
    public function daysLater(int $days): void
    {
        $this->clock->setTo($this->clock->now()->modify("+$days days"));
    }

    #[Given('the peaks are refreshed')]
    public function refresh(): void
    {
        $this->lastResult->value = $this->refresh->run($this->clock->now());
    }

    #[Then('the map was asked for :countries')]
    public function askedFor(string $countries): void
    {
        Assert::same(implode(', ', $this->map->asked), $countries);
    }

    #[Then('the hub knows :first peaks of :country and :second of :other')]
    public function knows(int $first, string $country, int $second, string $other): void
    {
        Assert::same([$this->peaks->countOf($country), $this->peaks->countOf($other)], [$first, $second]);
    }

    #[Then('the refresh is worth another try soon')]
    public function worthAnotherTry(): void
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, PeaksReport::class);
        Assert::notNull($report->error);
        Assert::true($report->busy);
    }

    #[Then('the refresh stopped early')]
    public function stoppedEarly(): void
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, PeaksReport::class);
        Assert::notNull($report->error);
    }
}
