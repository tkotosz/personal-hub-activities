<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** What an activity file says about the activity as a whole (its session). */
final readonly class Recording
{
    public function __construct(
        public ?Sport $sport,
        public ?DateTimeImmutable $startedAt,
        public ?int $durationSeconds,
        public ?float $distanceMeters,
        public ?float $elevationGainMeters,
        public Track $track,
    ) {
    }
}
