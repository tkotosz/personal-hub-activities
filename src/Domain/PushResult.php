<?php

declare(strict_types=1);

namespace App\Domain;

/** What a push to a title target came to, and the id of the target's copy when it was found. */
final readonly class PushResult
{
    public function __construct(
        public PushOutcome $outcome,
        /** The target's id of the activity (Strava's activity id, Ride with GPS's trip id). */
        public ?string $externalId = null,
    ) {
    }
}
