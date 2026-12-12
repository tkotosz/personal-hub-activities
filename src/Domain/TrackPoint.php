<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** One recorded point; anything not recorded is null. */
final readonly class TrackPoint
{
    public function __construct(
        public DateTimeImmutable $time,
        public ?float $latitude,
        public ?float $longitude,
        public ?float $elevationMeters,
        public ?int $heartRate,
        public ?int $power,
        public ?int $cadence,
    ) {
    }
}
