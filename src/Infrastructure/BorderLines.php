<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\InvalidValue;
use App\Domain\Outline;
use App\Domain\SimplerLine;

/**
 * The lines a border is made of on the map, joined into closed rings.
 *
 * Neighbors share the line between them, and each line is made simpler by itself, before it is
 * joined: so the borders of two neighbors stay the same there, without a gap or an overlap.
 */
final readonly class BorderLines
{
    /** @param list<list<array{float, float}>> $lines latitudes and longitudes, in degrees */
    public function __construct(private array $lines)
    {
    }

    public function simpler(float $toleranceMeters): self
    {
        return new self(array_map(
            static fn (array $line): array => SimplerLine::of($line, $toleranceMeters),
            $this->lines,
        ));
    }

    /** Null when the lines do not close, or nothing is left between them. */
    public function outline(): ?Outline
    {
        $lines = $this->lines;
        /** @var array<string, list<int>> $endingAt the lines by the places of their two ends */
        $endingAt = [];
        foreach ($lines as $i => $line) {
            if ($line === []) {
                unset($lines[$i]);
                continue;
            }
            $endingAt[self::key($line[0])][] = $i;
            $endingAt[self::key($line[count($line) - 1])][] = $i;
        }
        $rings = [];
        while ($lines !== []) {
            $first = array_key_first($lines);
            $ring = $lines[$first];
            unset($lines[$first]);
            while (self::key($ring[0]) !== ($end = self::key($ring[count($ring) - 1]))) {
                $next = array_find($endingAt[$end] ?? [], static fn (int $i): bool => isset($lines[$i]));
                if ($next === null) {
                    return null;
                }
                $line = $lines[$next];
                unset($lines[$next]);
                $line = self::key($line[0]) === $end ? $line : array_reverse($line);
                array_push($ring, ...array_slice($line, 1));
            }
            // its last corner is the first again
            $flat = [];
            foreach (array_slice($ring, 0, -1) as [$latitude, $longitude]) {
                // to about a meter
                $flat[] = round($latitude, 5);
                $flat[] = round($longitude, 5);
            }
            if (count($flat) >= 6) {
                $rings[] = $flat;
            }
        }
        $outline = Outline::from($rings);

        return $outline instanceof InvalidValue ? null : $outline;
    }

    /** @param array{float, float} $place */
    private static function key(array $place): string
    {
        return $place[0] . ' ' . $place[1];
    }
}
