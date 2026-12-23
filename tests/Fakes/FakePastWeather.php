<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\PastWeather;
use App\Domain\PointWeather;
use App\Domain\WeatherPoint;
use App\Domain\WeatherUnavailable;

/** The weather as the tests set it up, by the time of day; one weather everywhere. */
final class FakePastWeather implements PastWeather
{
    /** @var array<string, PointWeather> "08:30" => the weather from then on */
    public array $from = [];
    public bool $down = false;
    /** @var list<list<string>> for each time it was asked, the times of day asked for */
    public array $asked = [];

    public function at(array $points): array
    {
        $times = array_map(static fn (WeatherPoint $p): string => $p->time->format('H:i'), $points);
        $this->asked[] = $times;
        if ($this->down) {
            throw new WeatherUnavailable('The weather is down.');
        }
        ksort($this->from);
        $known = [];
        foreach ($times as $time) {
            $then = null;
            foreach ($this->from as $since => $weather) {
                $then = $since <= $time ? $weather : $then;
            }
            if ($then !== null) {
                $known[] = $then;
            }
        }

        return $known;
    }
}
