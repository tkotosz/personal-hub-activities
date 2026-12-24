<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The weather an activity had: averages of the points along its track, the strongest gust, and the
 * one sky that tells it best (Sky::ofAll).
 * Temperatures in °C, the wind in meters per second.
 */
final readonly class ActivityWeather
{
    public function __construct(
        public float $temperature,
        public float $lowest,
        public float $highest,
        public float $feelsLike,
        public float $wind,
        public float $gusts,
        /** Where the wind came from, in degrees (0 to 359): 0 is north, 90 east. */
        public int $windDirection,
        public Sky $sky = Sky::Unknown,
        /** Whether the sun was up for half of it or more: a clear sky at night has no sun. */
        public bool $daylight = true,
    ) {
    }

    /** @param non-empty-list<PointWeather> $points */
    public static function of(array $points): self
    {
        $temperatures = array_map(static fn (PointWeather $p): float => $p->temperature, $points);

        return new self(
            self::average($temperatures),
            min($temperatures),
            max($temperatures),
            self::average(array_map(static fn (PointWeather $p): float => $p->feelsLike, $points)),
            self::average(array_map(static fn (PointWeather $p): float => $p->wind, $points)),
            max(array_map(static fn (PointWeather $p): float => $p->gusts, $points)),
            self::direction($points),
            Sky::ofAll(array_map(static fn (PointWeather $p): Sky => $p->sky, $points)),
            count(array_filter($points, static fn (PointWeather $p): bool => $p->daylight)) * 2 >= count($points),
        );
    }

    /** @param non-empty-list<float> $values */
    private static function average(array $values): float
    {
        return round(array_sum($values) / count($values), 1);
    }

    /**
     * The direction of all the wind added up, so a strong wind counts for more than a breeze, and
     * 350 and 10 degrees make north, not south.
     *
     * @param non-empty-list<PointWeather> $points
     */
    private static function direction(array $points): int
    {
        $east = $north = 0.0;
        foreach ($points as $point) {
            $east += $point->wind * sin(deg2rad($point->windDirection));
            $north += $point->wind * cos(deg2rad($point->windDirection));
        }

        return ((int) round(rad2deg(atan2($east, $north))) + 360) % 360;
    }
}
