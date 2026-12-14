<?php

declare(strict_types=1);

namespace App\Application\MatchCopies\Data;

/** What one run of MatchCopies did, over all listed targets. */
final readonly class MatchReport
{
    public function __construct(
        /** Copies newly linked to an activity, each with its name owed there. */
        public int $linked,
        /** Targets whose list could not be read whole: nothing linked there this run. */
        public int $failed,
    ) {
    }
}
