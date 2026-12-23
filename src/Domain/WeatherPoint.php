<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Where the owner was, and when: what the weather is asked for. */
final readonly class WeatherPoint
{
    /** A long activity is asked about more sparsely, so it never takes more points than this. */
    public const int MOST = 12;
    private const int EVERY_SECONDS = 1800;

    public function __construct(public Position $position, public DateTimeImmutable $time)
    {
    }

    /**
     * The points of a track to ask the weather for: its start, every half an hour, and its end.
     *
     * @return list<self> none when the track has no positions
     */
    public static function along(Track $track): array
    {
        $places = self::places($track);
        if ($places === []) {
            return [];
        }
        $start = $places[0]->time->getTimestamp();
        $seconds = max(0, $places[count($places) - 1]->time->getTimestamp() - $start);
        $step = max((float) self::EVERY_SECONDS, $seconds / (self::MOST - 1));
        $points = [];
        for ($at = 0.0; $at < $seconds - 1; $at += $step) {
            $points[] = self::closest($places, $start + (int) round($at));
        }
        $points[] = $places[count($places) - 1];

        return $points;
    }

    /** @return list<self> */
    private static function places(Track $track): array
    {
        $places = [];
        foreach ($track->points as $point) {
            if ($point->latitude === null || $point->longitude === null) {
                continue;
            }
            $position = Position::from($point->latitude, $point->longitude);
            if ($position instanceof Position) {
                $places[] = new self($position, $point->time);
            }
        }

        return $places;
    }

    /** @param non-empty-list<self> $places */
    private static function closest(array $places, int $timestamp): self
    {
        $best = $places[0];
        foreach ($places as $place) {
            if (
                abs($place->time->getTimestamp() - $timestamp) < abs($best->time->getTimestamp() - $timestamp)
            ) {
                $best = $place;
            }
        }

        return $best;
    }
}
