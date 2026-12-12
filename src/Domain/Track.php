<?php

declare(strict_types=1);

namespace App\Domain;

/** An activity's recorded points, in time order. */
final readonly class Track
{
    /** @param list<TrackPoint> $points */
    public function __construct(public array $points)
    {
    }

    /**
     * At most the given number of points, evenly spread, the first and last kept: the shape of a
     * long track for a client that needs no more.
     */
    public function thinnedTo(int $maxPoints): self
    {
        $count = count($this->points);
        if ($count <= $maxPoints) {
            return $this;
        }
        if ($maxPoints <= 1) {
            return new self(array_slice($this->points, 0, 1));
        }
        $thinned = [];
        $step = ($count - 1) / ($maxPoints - 1);
        for ($i = 0; $i < $maxPoints; $i++) {
            $thinned[] = $this->points[(int) round($i * $step)];
        }

        return new self($thinned);
    }
}
