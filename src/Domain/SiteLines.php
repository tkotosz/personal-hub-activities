<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The routes on the map of the owner's site: every way they went as a faint line, for anyone to see.
 * Nothing says which lines belong together, what they were or when: they are in the order of their own
 * text. They are coarser than in the hub, as the map shows all of them from far away.
 */
final readonly class SiteLines
{
    /** No place of the hub's route is farther from its line here than this. */
    private const float TOLERANCE_METERS = 50.0;
    /** About 11 meters: finer would only make the text longer. */
    public const int DECIMALS = 4;

    /** @param list<string> $lines each as EncodedLine writes it with DECIMALS */
    public function __construct(
        public array $lines,
        /** How many activities they come from. */
        public int $routeCount,
    ) {
    }

    /** @param iterable<list<string>> $routes the lines of one activity at a time (Route) */
    public static function of(iterable $routes): self
    {
        $lines = [];
        $routeCount = 0;
        foreach ($routes as $route) {
            $before = count($lines);
            foreach ($route as $line) {
                $simpler = self::simpler($line);
                if ($simpler !== null) {
                    $lines[] = $simpler;
                }
            }
            $routeCount += count($lines) > $before ? 1 : 0;
        }
        sort($lines, SORT_STRING);

        return new self($lines, $routeCount);
    }

    /** Null when it never leaves one place: a rest, or a round smaller than the tolerance. */
    private static function simpler(string $line): ?string
    {
        $places = [];
        foreach (SimplerLine::of(EncodedLine::read($line), self::TOLERANCE_METERS) as [$latitude, $longitude]) {
            $place = [round($latitude, self::DECIMALS), round($longitude, self::DECIMALS)];
            if ($places === [] || $place !== $places[array_key_last($places)]) {
                $places[] = $place;
            }
        }

        return count($places) < 2 ? null : EncodedLine::of($places, self::DECIMALS);
    }
}
