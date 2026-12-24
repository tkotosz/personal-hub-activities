<?php

declare(strict_types=1);

namespace App\Domain;

/** The part of the map between two latitudes and two longitudes, in degrees. */
final readonly class Area
{
    public function __construct(
        public float $south,
        public float $north,
        public float $west,
        public float $east,
    ) {
    }

    /** The smallest one holding every recorded position; null when the track has none. */
    public static function of(Track $track): ?self
    {
        $latitudes = $longitudes = [];
        foreach ($track->points as $point) {
            if ($point->latitude !== null && $point->longitude !== null) {
                $latitudes[] = $point->latitude;
                $longitudes[] = $point->longitude;
            }
        }

        return $latitudes === [] || $longitudes === []
            ? null
            : new self(min($latitudes), max($latitudes), min($longitudes), max($longitudes));
    }

    public function widenedBy(float $degrees): self
    {
        return new self(
            $this->south - $degrees,
            $this->north + $degrees,
            $this->west - $degrees,
            $this->east + $degrees,
        );
    }

    public function holds(Position $position): bool
    {
        return $position->latitude >= $this->south && $position->latitude <= $this->north
            && $position->longitude >= $this->west && $position->longitude <= $this->east;
    }

    public function overlaps(self $other): bool
    {
        return $this->south <= $other->north && $this->north >= $other->south
            && $this->west <= $other->east && $this->east >= $other->west;
    }
}
