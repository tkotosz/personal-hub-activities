<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\PastWeather;
use App\Domain\PointWeather;
use App\Domain\Sky;
use App\Domain\WeatherPoint;
use App\Domain\WeatherUnavailable;
use Safe\Exceptions\JsonException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;

/**
 * Past weather from Open-Meteo's Historical Forecast API
 * (https://open-meteo.com/en/docs/historical-forecast-api, read 2026-12-23): free for private use up
 * to 10,000 calls a day, without a key, where each place of a request counts as a call. It has
 * every hour from 2017 until now; the few days of 2016 it accepts hold nothing. The data is under
 * CC BY 4.0: whoever shows it names "Weather data by Open-Meteo.com".
 *
 * - **What is sent:** the places, rounded to two decimals (about a kilometer), and the days.
 *   Nothing else. Give it an HTTP client without a logger: the addresses hold the places.
 * - **The hour** taken is the one closest to each point's time. Not for the sky: rain is told of the
 *   hour before (14:00 has what fell from 13:00), so it is the hour the point is in, by its end.
 * - **Slow at first:** days it has not read lately take it some seconds, and those of 2023 took 15 to
 *   43 seconds (measured 2026-12-24). It gets 75: the worker does nothing else meanwhile, but only
 *   the history is that slow, and names go out in a job of their own.
 */
final readonly class OpenMeteoHistory implements PastWeather
{
    private const int FIRST_YEAR = 2016;
    private const int HOUR = 3600;
    private const array VALUES = [
        'temperature_2m',
        'apparent_temperature',
        'wind_speed_10m',
        'wind_gusts_10m',
        'wind_direction_10m',
    ];
    /** Not every hour has to have them. */
    private const array SKY = ['weather_code', 'precipitation'];
    private const string DAYLIGHT = 'is_day';

    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    public function at(array $points): array
    {
        $hours = array_map(self::hour(...), $points);
        $latitudes = array_map(static fn (WeatherPoint $p): float => $p->position->latitude, $points);
        $longitudes = array_map(static fn (WeatherPoint $p): float => $p->position->longitude, $points);
        if ((int) gmdate('Y', min($hours)) < self::FIRST_YEAR) {
            return [];
        }
        $places = $this->ask([
            'latitude' => self::degrees($latitudes),
            'longitude' => self::degrees($longitudes),
            'start_date' => gmdate('Y-m-d', min($hours)),
            'end_date' => gmdate('Y-m-d', max(array_map(self::hourEnd(...), $points))),
            'hourly' => implode(',', [...self::VALUES, ...self::SKY, self::DAYLIGHT]),
            'timeformat' => 'unixtime',
            'wind_speed_unit' => 'ms',
        ]);
        if (count($places) !== count($points)) {
            throw new WeatherUnavailable('Open-Meteo did not answer for every place.');
        }
        $known = [];
        foreach ($places as $i => $place) {
            $weather = self::read($place, $hours[$i], self::hourEnd($points[$i]));
            if ($weather !== null) {
                $known[] = $weather;
            }
        }

        return $known;
    }

    /**
     * @param array<string, string> $query
     * @return list<mixed> the answer for each place, in the order asked
     */
    private function ask(array $query): array
    {
        try {
            $response = $this->http->request('GET', $this->url, [
                'query' => $query,
                'headers' => ['Accept' => 'application/json'],
                'timeout' => 75,
                'max_duration' => 90,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new WeatherUnavailable(sprintf('Open-Meteo answered %d.', $status));
            }
            $answer = json_decode($response->getContent(), true);
        } catch (ExceptionInterface | JsonException) {
            // without the cause: its message holds the address, and that the places
            throw new WeatherUnavailable('Open-Meteo did not answer.');
        }
        if (!is_array($answer)) {
            throw new WeatherUnavailable('Open-Meteo answered something that is no weather.');
        }

        // one place is answered by itself, several as a list
        return array_is_list($answer) ? $answer : [$answer];
    }

    /** The weather of one hour; null when a value is not known for it. */
    private static function read(mixed $place, int $hour, int $skyHour): ?PointWeather
    {
        $hourly = is_array($place) ? $place['hourly'] ?? null : null;
        $times = is_array($hourly) ? $hourly['time'] ?? null : null;
        if (!is_array($hourly) || !is_array($times)) {
            throw new WeatherUnavailable('Open-Meteo answered something that is no weather.');
        }
        $values = [];
        foreach ([...self::VALUES, ...self::SKY, self::DAYLIGHT] as $name) {
            $row = array_search(in_array($name, self::SKY, true) ? $skyHour : $hour, $times, true);
            $column = $hourly[$name] ?? null;
            $value = is_array($column) && $row !== false ? $column[$row] ?? null : null;
            $values[$name] = is_int($value) || is_float($value) ? (float) $value : null;
        }
        if (
            $values['temperature_2m'] === null
            || $values['apparent_temperature'] === null
            || $values['wind_speed_10m'] === null
            || $values['wind_gusts_10m'] === null
            || $values['wind_direction_10m'] === null
        ) {
            return null;
        }

        return new PointWeather(
            $values['temperature_2m'],
            $values['apparent_temperature'],
            $values['wind_speed_10m'],
            $values['wind_gusts_10m'],
            $values['wind_direction_10m'],
            $values['weather_code'] === null || $values['precipitation'] === null
                ? Sky::Unknown
                : Sky::of((int) $values['weather_code'], $values['precipitation']),
            $values[self::DAYLIGHT] !== 0.0,
        );
    }

    private static function hour(WeatherPoint $point): int
    {
        return (int) round($point->time->getTimestamp() / self::HOUR) * self::HOUR;
    }

    private static function hourEnd(WeatherPoint $point): int
    {
        return (int) ceil($point->time->getTimestamp() / self::HOUR) * self::HOUR;
    }

    /** @param list<float> $degrees */
    private static function degrees(array $degrees): string
    {
        return implode(',', array_map(static fn (float $d): string => sprintf('%.2F', $d), $degrees));
    }
}
