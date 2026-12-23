<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A peak or pass an activity reached: when its track was closest to it, and how close. */
final readonly class SummitVisit
{
    public function __construct(
        public Peak $peak,
        public DateTimeImmutable $reachedAt,
        public float $distanceMeters,
    ) {
    }
}
