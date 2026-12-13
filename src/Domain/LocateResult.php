<?php

declare(strict_types=1);

namespace App\Domain;

/** What a lookup on a title target came to, and the id of its copy when found. */
final readonly class LocateResult
{
    public function __construct(
        public LocateOutcome $outcome,
        /** The target's id of the activity (Strava's activity id, Ride with GPS's trip id). */
        public ?string $externalId = null,
    ) {
    }
}
