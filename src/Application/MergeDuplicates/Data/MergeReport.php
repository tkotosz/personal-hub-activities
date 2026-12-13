<?php

declare(strict_types=1);

namespace App\Application\MergeDuplicates\Data;

final readonly class MergeReport
{
    public function __construct(
        /** Activities from a Strava export that were a Garmin activity too: merged into it. */
        public int $merged,
        /** Of those, the Garmin ones that still had Garmin's name and took the export's. */
        public int $named,
    ) {
    }
}
