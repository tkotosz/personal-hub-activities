<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\PointWeather;
use App\Domain\Position;
use App\Domain\Sky;
use App\Domain\WeatherPoint;
use App\Domain\WeatherUnavailable;
use App\Infrastructure\OpenMeteoHistory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\parse_url;

/** Open-Meteo's answers as it gives them (tried 2026-12-23), with made-up values. */
final class OpenMeteoHistoryTest extends TestCase
{
    public function testTakesTheClosestHourAtEachPlace(): void
    {
        $asked = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$asked): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $asked);

            return new MockResponse(json_encode([
                self::place('2026-12-01', 48, ['temperature_2m' => [23 => 4.5]]),
                self::place('2026-12-01', 48, ['temperature_2m' => [24 => -2]]),
            ]));
        });

        $weather = self::history($http)->at([
            self::point(10.12345, 20.98765, '2026-12-01T22:40:00Z'),
            self::point(10.2, -21.0, '2026-12-01T23:40:00Z'),
        ]);

        self::assertSame([4.5, -2.0], [$weather[0]->temperature, $weather[1]->temperature]);
        self::assertSame(
            [1.0, 3.6, 8.3, 325.0],
            [$weather[0]->feelsLike, $weather[0]->wind, $weather[0]->gusts, $weather[0]->windDirection],
        );
        self::assertSame([
            'latitude' => '10.12,10.20',
            'longitude' => '20.99,-21.00',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
            'hourly' => 'temperature_2m,apparent_temperature,wind_speed_10m,wind_gusts_10m,wind_direction_10m'
                . ',weather_code,precipitation,is_day',
            'timeformat' => 'unixtime',
            'wind_speed_unit' => 'ms',
        ], $asked);
    }

    public function testOnePlaceIsAnsweredByItself(): void
    {
        $http = new MockHttpClient(new MockResponse(json_encode(self::place('2026-12-01', 24, []))));

        self::assertCount(1, self::history($http)->at([self::point(10.0, 20.0, '2026-12-01T08:00:00Z')]));
    }

    public function testAnHourWithoutAValueIsNotKnown(): void
    {
        $http = new MockHttpClient(new MockResponse(json_encode([
            self::place('2026-12-01', 24, ['wind_gusts_10m' => [8 => null]]),
            self::place('2026-12-01', 24, []),
        ])));

        self::assertCount(1, self::history($http)->at([
            self::point(10.0, 20.0, '2026-12-01T08:00:00Z'),
            self::point(10.0, 20.0, '2026-12-01T09:00:00Z'),
        ]));
    }

    public function testTheSkyAndWhetherItWasDay(): void
    {
        $http = new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode(self::place(
            '2026-12-01',
            24,
            [
                'weather_code' => [8 => 61, 9 => 61, 10 => null],
                'precipitation' => [8 => 1.5, 9 => 0.1],
                'is_day' => [8 => 0],
            ],
        ))));
        $at = static fn (int $hour): PointWeather => self::history($http)->at([
            self::point(10.0, 20.0, sprintf('2026-12-01T%02d:00:00Z', $hour)),
        ])[0];

        self::assertSame([Sky::Rain, false], [$at(8)->sky, $at(8)->daylight]);
        self::assertSame([Sky::Overcast, true], [$at(9)->sky, $at(9)->daylight]);
        self::assertSame(Sky::Unknown, $at(10)->sky);
    }

    public function testTheRainIsOfTheHourThePointIsIn(): void
    {
        $http = new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode(self::place(
            '2026-12-01',
            24,
            [
                'temperature_2m' => [14 => 9.5],
                'weather_code' => [14 => 61],
                'precipitation' => [14 => 2.0],
            ],
        ))));
        $at = static fn (string $time): PointWeather => self::history($http)->at([
            self::point(10.0, 20.0, "2026-12-01T$time:00Z"),
        ])[0];

        self::assertSame([7.5, Sky::Rain], [$at('13:09')->temperature, $at('13:09')->sky], 'it fell from 13 to 14');
        self::assertSame([9.5, Sky::Overcast], [$at('14:09')->temperature, $at('14:09')->sky], 'over by then');
    }

    public function testNothingIsAskedFromBeforeItsRecords(): void
    {
        $http = new MockHttpClient(static fn () => self::fail('no request'));

        self::assertSame([], self::history($http)->at([self::point(10.0, 20.0, '2015-12-01T08:00:00Z')]));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function badAnswers(): iterable
    {
        yield 'over the limit' => [new MockResponse('{"error":true}', ['http_code' => 429])];
        yield 'down' => [new MockResponse('', ['error' => 'no route'])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'no weather' => [new MockResponse('{"latitude": 10}')];
        yield 'not a place' => [new MockResponse('"sunny"')];
        yield 'too few places' => [new MockResponse('[]')];
    }

    #[DataProvider('badAnswers')]
    public function testAnythingElseIsUnavailable(MockResponse $answer): void
    {
        $this->expectException(WeatherUnavailable::class);

        self::history(new MockHttpClient($answer))->at([self::point(10.0, 20.0, '2026-12-01T08:00:00Z')]);
    }

    public function testAFailureDoesNotTellThePlace(): void
    {
        $http = new MockHttpClient(new MockResponse('', ['error' => 'no route to latitude=10.00']));
        try {
            self::history($http)->at([self::point(10.0, 20.0, '2026-12-01T08:00:00Z')]);
            self::fail('unavailable');
        } catch (WeatherUnavailable $e) {
            self::assertSame('Open-Meteo did not answer.', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    private static function history(MockHttpClient $http): OpenMeteoHistory
    {
        return new OpenMeteoHistory($http, 'https://weather.test/v1/forecast');
    }

    private static function point(float $latitude, float $longitude, string $time): WeatherPoint
    {
        return new WeatherPoint(Position::fromTrusted($latitude, $longitude), new DateTimeImmutable($time));
    }

    /**
     * @param array<string, array<int, float|int|null>> $but values that differ, by name and hour
     * @return array<string, mixed>
     */
    private static function place(string $day, int $hours, array $but): array
    {
        $start = new DateTimeImmutable($day . 'T00:00:00Z')->getTimestamp();
        $usual = [
            'temperature_2m' => 7.5,
            'apparent_temperature' => 1,
            'wind_speed_10m' => 3.6,
            'wind_gusts_10m' => 8.3,
            'wind_direction_10m' => 325,
            'weather_code' => 3,
            'precipitation' => 0,
            'is_day' => 1,
        ];
        $hourly = ['time' => array_map(static fn (int $h): int => $start + $h * 3600, range(0, $hours - 1))];
        foreach ($usual as $name => $value) {
            $hourly[$name] = array_replace(array_fill(0, $hours, $value), $but[$name] ?? []);
        }

        return ['latitude' => 10.1, 'longitude' => 20.9, 'hourly' => $hourly];
    }
}
