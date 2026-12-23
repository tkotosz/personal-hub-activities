<?php

declare(strict_types=1);

namespace App\Domain;

/** The weather that was, at a place in an hour. */
interface PastWeather
{
    /**
     * @param non-empty-list<WeatherPoint> $points
     * @return list<PointWeather> of the points it is known for: possibly fewer, or none
     * @throws WeatherUnavailable
     */
    public function at(array $points): array;
}
