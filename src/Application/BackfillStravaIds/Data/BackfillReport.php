<?php

declare(strict_types=1);

namespace App\Application\BackfillStravaIds\Data;

/** How many lines of the export gave an activity its Strava id; why a line did not. */
final readonly class BackfillReport
{
    public function __construct(
        /** Lines whose activity got its Strava id now (or a different one). */
        public int $remembered,
        /** Lines whose activity had that id already. */
        public int $alreadyKnown,
        /** Lines without an activity in the hub. */
        public int $unmatched,
        public ?string $error,
    ) {
    }
}
