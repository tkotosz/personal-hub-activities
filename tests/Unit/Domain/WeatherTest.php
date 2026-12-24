<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\ActivityWeather;
use App\Domain\PointWeather;
use App\Domain\Sky;
use App\Domain\Track;
use App\Domain\TrackPoint;
use App\Domain\WeatherPoint;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WeatherTest extends TestCase
{
    /** @return iterable<string, array{list<int>, list<int>}> */
    public static function tracks(): iterable
    {
        yield 'one point' => [[0], [0]];
        yield 'under half an hour' => [[0, 10, 20], [0, 20]];
        yield 'exactly an hour' => [range(0, 60), [0, 30, 60]];
        yield 'a little over' => [range(0, 65), [0, 30, 60, 65]];
        yield 'a pause: the closest there is' => [[0, 5, 50, 55], [0, 50, 55]];
        yield 'two days' => [range(0, 2200, 10), [0, 200, 400, 600, 800, 1000, 1200, 1400, 1600, 1800, 2000, 2200]];
    }

    /**
     * @param list<int> $recorded minutes with a position
     * @param list<int> $asked
     */
    #[DataProvider('tracks')]
    public function testAsksAlongTheTrack(array $recorded, array $asked): void
    {
        $start = new DateTimeImmutable('2026-12-01T08:00:00Z');
        $points = array_map(static fn (int $minute): TrackPoint => new TrackPoint(
            $start->modify("+$minute minutes"),
            10.0,
            20.0,
            null,
            null,
            null,
            null,
        ), $recorded);

        self::assertSame($asked, array_map(
            static fn (WeatherPoint $p): int => intdiv($p->time->getTimestamp() - $start->getTimestamp(), 60),
            WeatherPoint::along(new Track($points)),
        ));
    }

    public function testATrackWithoutPositionsAsksNothing(): void
    {
        $indoors = new TrackPoint(new DateTimeImmutable('2026-12-01T08:00:00Z'), null, null, null, 120, null, null);

        self::assertSame([], WeatherPoint::along(new Track([$indoors])));
    }

    /** @return iterable<string, array{list<array{float, float}>, int}> */
    public static function winds(): iterable
    {
        yield 'around north' => [[[3.0, 350.0], [3.0, 10.0]], 0];
        yield 'the stronger one counts for more' => [[[9.0, 90.0], [1.0, 180.0]], 96];
        yield 'from the west' => [[[4.0, 270.0]], 270];
        yield 'no wind' => [[[0.0, 123.0]], 0];
    }

    /** @param non-empty-list<array{float, float}> $winds */
    #[DataProvider('winds')]
    public function testTheDirectionIsOfAllTheWind(array $winds, int $direction): void
    {
        $weather = ActivityWeather::of(array_map(
            static fn (array $wind): PointWeather => new PointWeather(1.0, 1.0, $wind[0], 9.0, $wind[1]),
            $winds,
        ));

        self::assertSame($direction, $weather->windDirection);
    }

    /** @return iterable<string, array{int, float, Sky}> */
    public static function hours(): iterable
    {
        yield 'sunny' => [0, 0.0, Sky::Clear];
        yield 'fog' => [48, 0.0, Sky::Fog];
        yield 'rain' => [61, 0.3, Sky::Rain];
        yield 'a few drops' => [61, 0.2, Sky::Overcast];
        yield 'showers' => [80, 1.2, Sky::Showers];
        yield 'a cloudburst' => [82, 9.0, Sky::HeavyRain];
        yield 'light snow' => [71, 0.1, Sky::Snow];
        yield 'a few flakes' => [71, 0.0, Sky::Overcast];
        yield 'thunder far away' => [95, 0.0, Sky::Overcast];
        yield 'a kind nobody knows' => [42, 5.0, Sky::Unknown];
    }

    #[DataProvider('hours')]
    public function testTheSkyOfAnHour(int $code, float $millimeters, Sky $sky): void
    {
        self::assertSame($sky, Sky::of($code, $millimeters));
    }

    /** @return iterable<string, array{list<Sky>, Sky}> */
    public static function skies(): iterable
    {
        yield 'the most common' => [[Sky::Clear, Sky::Clear, Sky::Overcast], Sky::Clear];
        yield 'as common: the one with more clouds' => [[Sky::Overcast, Sky::Clear], Sky::Overcast];
        yield 'rain at one point' => [[Sky::Clear, Sky::Rain, Sky::Clear], Sky::Rain];
        yield 'the worst of it' => [[Sky::Rain, Sky::Thunderstorm, Sky::Drizzle], Sky::Thunderstorm];
        yield 'what is known' => [[Sky::Unknown, Sky::Unknown, Sky::MostlyClear], Sky::MostlyClear];
        yield 'nothing known' => [[Sky::Unknown], Sky::Unknown];
    }

    /** @param non-empty-list<Sky> $skies */
    #[DataProvider('skies')]
    public function testTheSkyOfAnActivity(array $skies, Sky $sky): void
    {
        self::assertSame($sky, ActivityWeather::of(array_map(
            static fn (Sky $s): PointWeather => new PointWeather(1.0, 1.0, 1.0, 1.0, 0.0, $s),
            $skies,
        ))->sky);
    }

    public function testDaylightIsForHalfOfItOrMore(): void
    {
        $day = new PointWeather(1.0, 1.0, 1.0, 1.0, 0.0);
        $night = new PointWeather(1.0, 1.0, 1.0, 1.0, 0.0, daylight: false);

        self::assertTrue(ActivityWeather::of([$night, $day])->daylight);
        self::assertFalse(ActivityWeather::of([$night, $day, $night])->daylight);
    }
}
