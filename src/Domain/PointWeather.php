<?php

declare(strict_types=1);

namespace App\Domain;

/** The weather at one place in one hour. Temperatures in °C, the wind in meters per second. */
final readonly class PointWeather
{
    public function __construct(
        public float $temperature,
        public float $feelsLike,
        public float $wind,
        public float $gusts,
        /** Where the wind comes from, in degrees: 0 is north, 90 east. */
        public float $windDirection,
        public Sky $sky = Sky::Unknown,
        /** Whether the sun was up. */
        public bool $daylight = true,
    ) {
    }
}
