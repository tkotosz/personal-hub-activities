<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An activity as Garmin lists it. */
final readonly class GarminActivity
{
    public function __construct(
        public GarminActivityId $id,
        public Sport $sport,
        public DateTimeImmutable $startedAt,
        public int $durationSeconds,
        public float $distanceMeters,
        public ?float $elevationGainMeters,
        public ActivityName $name,
        /** Null when Garmin gives none. */
        public ?Description $description,
        /** A manual entry has no file. */
        public bool $manual,
    ) {
    }
}
