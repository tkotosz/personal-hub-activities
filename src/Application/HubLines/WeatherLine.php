<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Domain\Activity;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;

/**
 * The weather: `🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h`; with both ends of the
 * temperature (`4–11 °C`) when it changed a lot.
 */
final readonly class WeatherLine implements HubLine
{
    private const string TEMPERATURE = '🌡️ ';
    private const string WIND = ' • 💨 ';
    /** °C between the lowest and the highest from which both are written. */
    private const float CHANGED_BY = 5.0;
    private const array POINTS = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];

    public function __construct(private ActivityWeathers $weathers)
    {
    }

    public function of(Activity $activity): ?string
    {
        $weather = $this->weathers->of($activity->id);

        return $weather === null ? null : sprintf(
            self::TEMPERATURE . '%s °C (feels like %d °C)' . self::WIND . '%d km/h %s, gusts %d km/h',
            self::temperature($weather),
            (int) round($weather->feelsLike),
            self::kilometersPerHour($weather->wind),
            self::POINTS[(int) round($weather->windDirection / 45) % 8],
            self::kilometersPerHour($weather->gusts),
        );
    }

    public function recognizes(string $line): bool
    {
        return str_starts_with($line, self::TEMPERATURE) && str_contains($line, self::WIND);
    }

    private static function temperature(ActivityWeather $weather): string
    {
        if ($weather->highest - $weather->lowest < self::CHANGED_BY) {
            return (string) (int) round($weather->temperature);
        }
        $lowest = (int) round($weather->lowest);

        // `-3 to 2`: a dash after a minus reads as another one
        return $lowest . ($lowest < 0 ? ' to ' : '–') . (int) round($weather->highest);
    }

    private static function kilometersPerHour(float $metersPerSecond): int
    {
        return (int) round($metersPerSecond * 3.6);
    }
}
