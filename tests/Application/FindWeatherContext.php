<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindWeather\Data\WeatherReport;
use App\Application\FindWeather\FindWeather;
use App\Domain\Activity;
use App\Domain\ActivityFiles;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use App\Domain\PointWeather;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\FakePastWeather;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestActivity;
use App\Tests\TestFit;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The FindWeather use case (features/find_weather.feature). */
final class FindWeatherContext implements Context
{
    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly ActivityWeathers $weathers,
        private readonly ActivityFiles $files,
        private readonly FindWeather $find,
        private readonly FakePastWeather $past,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given(
        '/^from "([\d:]+)" on it was (\d+) °C, felt like (\d+) °C,'
        . ' with wind of (\d+) m\/s from (\d+)° and gusts of (\d+) m\/s$/',
    )]
    public function was(string $time, float $temperature, float $feels, float $wind, float $from, float $gusts): void
    {
        $this->past->from[$time] = new PointWeather($temperature, $feels, $wind, $gusts, $from);
    }

    /** A point a minute, on the way from one invented place to another. */
    #[Given('the hub has the :sport activity :garminId recorded from :start for :minutes minutes')]
    public function recorded(string $sport, string $garminId, string $start, int $minutes): void
    {
        $this->keep(self::garmin($garminId, $start, $sport), self::way($start, $minutes));
    }

    #[Given('the hub has the activity :name from a Strava export, recorded from :start for :minutes minutes')]
    public function exported(string $name, string $start, int $minutes): void
    {
        $activity = TestActivity::fromStravaExport('7001', Times::of($start)->format('c'), $name);
        $this->keep($activity, self::way($start, $minutes));
    }

    #[Given('the hub has the :sport activity :garminId recorded indoors from :start')]
    public function recordedIndoors(string $sport, string $garminId, string $start): void
    {
        $this->keep(self::garmin($garminId, $start, $sport), [['time' => Times::of($start)->format('c'), 'hr' => 120]]);
    }

    #[Given('the weather is down')]
    public function isDown(): void
    {
        $this->past->down = true;
    }

    #[When('the weather is back')]
    public function isBack(): void
    {
        $this->past->down = false;
    }

    #[When('the weather is looked up')]
    public function find(): void
    {
        $this->lastResult->value = $this->find->run($this->clock->now());
    }

    #[When('it is an hour later and the weather is looked up')]
    public function findLater(): void
    {
        $this->clock->setTo($this->clock->now()->modify('+1 hour'));
        $this->find();
    }

    #[Then('the weather was asked for :times')]
    public function askedFor(string $times): void
    {
        Assert::same(implode(', ', $this->past->asked[0] ?? []), $times);
    }

    #[Then('the weather was asked for a single time')]
    public function askedOnce(): void
    {
        Assert::count($this->past->asked, 1);
    }

    #[Then('the weather was not asked for')]
    public function notAsked(): void
    {
        Assert::same($this->past->asked, []);
    }

    #[Then('activity :garminId had :average °C, from :lowest °C to :highest °C, and felt like :feels °C')]
    public function had(string $garminId, float $average, float $lowest, float $highest, float $feels): void
    {
        $weather = $this->weatherOf($garminId);
        Assert::notNull($weather);
        Assert::same(
            [$weather->temperature, $weather->lowest, $weather->highest, $weather->feelsLike],
            [$average, $lowest, $highest, $feels],
        );
    }

    #[Then('/^activity (\d+) had wind of (\d+) m\/s from (\d+)° and gusts of (\d+) m\/s$/')]
    public function hadWind(string $garminId, float $wind, int $from, float $gusts): void
    {
        $weather = $this->weatherOf($garminId);
        Assert::notNull($weather);
        Assert::same([$weather->wind, $weather->windDirection, $weather->gusts], [$wind, $from, $gusts]);
    }

    #[Then('activity :garminId has no weather')]
    public function hasNone(string $garminId): void
    {
        Assert::null($this->weatherOf($garminId));
    }

    #[Then('no weather is left to look up')]
    public function noneLeft(): void
    {
        Assert::same($this->weathers->due($this->clock->now(), 10), []);
    }

    #[Then('the look-up stopped early')]
    public function stoppedEarly(): void
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, WeatherReport::class);
        Assert::notNull($report->error);
    }

    #[Then('the others are looked up in the next batch')]
    public function othersFollow(): void
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, WeatherReport::class);
        Assert::true($report->more);
    }

    #[Then('no other batch follows')]
    public function nothingFollows(): void
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, WeatherReport::class);
        Assert::false($report->more);
    }

    /** @return list<array{time: string, lat: float, lon: float}> */
    private static function way(string $start, int $minutes): array
    {
        return array_map(static fn (int $i): array => [
            'time' => Times::of($start)->modify("+$i minutes")->format('c'),
            'lat' => 10.0 + $i / 1000,
            'lon' => 20.0,
        ], range(0, $minutes));
    }

    private static function garmin(string $id, string $start, string $sport): Activity
    {
        return TestActivity::fromGarmin($id, Times::of($start)->format('c'), 'Activity ' . $id, sport: $sport);
    }

    /** @param list<array{time: string, lat?: float, lon?: float, hr?: int}> $points */
    private function keep(Activity $activity, array $points): void
    {
        $this->activities->add($activity);
        Assert::notNull($activity->filePath);
        $file = TestFit::of(2, $activity->startedAt->format('c'), 3600, 20000.0, 0, $points);
        $this->files->write($activity->filePath, $file);
    }

    private function weatherOf(string $garminId): ?ActivityWeather
    {
        return $this->weathers->of(Find::activity($this->activities, $garminId)->id);
    }
}
