<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The border of a place: one or more closed rings. A position is inside when a line from it to the
 * outside crosses the rings an odd number of times, so a ring within another one is a hole, and a
 * place may have parts that do not touch.
 */
final readonly class Outline
{
    /** Numbers in the shortest ring: three corners. */
    private const int SHORTEST = 6;

    /** @param non-empty-list<list<float>> $rings */
    private function __construct(
        /** Each one latitude, longitude, latitude, … in degrees; its last corner joins the first. */
        public array $rings,
    ) {
    }

    /** @param list<list<float>> $rings */
    public static function from(array $rings): self|InvalidValue
    {
        if ($rings === []) {
            return new InvalidValue('outline', 'REQUIRED', 'The outline has no ring.');
        }
        foreach ($rings as $ring) {
            if (count($ring) < self::SHORTEST || count($ring) % 2 !== 0) {
                return new InvalidValue('outline', 'INVALID_RING', 'A ring has no place within it.');
            }
        }

        return new self($rings);
    }

    /** @param list<list<float>> $rings from a trusted store: a mistake there is a bug */
    public static function fromTrusted(array $rings): self
    {
        $outline = self::from($rings);
        if ($outline instanceof InvalidValue) {
            throw new RuntimeException('Stored outline is not valid: ' . $outline->message);
        }

        return $outline;
    }

    public function holds(Position $position): bool
    {
        $latitude = $position->latitude;
        $longitude = $position->longitude;
        $isInside = false;
        foreach ($this->rings as $ring) {
            $count = count($ring);
            $lastLatitude = $ring[$count - 2];
            $lastLongitude = $ring[$count - 1];
            for ($i = 0; $i < $count; $i += 2) {
                $nextLatitude = $ring[$i];
                $nextLongitude = $ring[$i + 1];
                if (
                    ($nextLatitude > $latitude) !== ($lastLatitude > $latitude)
                    && $longitude < ($lastLongitude - $nextLongitude) * ($latitude - $nextLatitude)
                        / ($lastLatitude - $nextLatitude) + $nextLongitude
                ) {
                    $isInside = !$isInside;
                }
                $lastLatitude = $nextLatitude;
                $lastLongitude = $nextLongitude;
            }
        }

        return $isInside;
    }

    /** The smallest area holding all of it. */
    public function area(): Area
    {
        $south = $west = INF;
        $north = $east = -INF;
        foreach ($this->rings as $ring) {
            foreach ($ring as $i => $degrees) {
                if ($i % 2 === 0) {
                    $south = min($south, $degrees);
                    $north = max($north, $degrees);
                } else {
                    $west = min($west, $degrees);
                    $east = max($east, $degrees);
                }
            }
        }

        return new Area($south, $north, $west, $east);
    }
}
