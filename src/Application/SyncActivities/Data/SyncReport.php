<?php

declare(strict_types=1);

namespace App\Application\SyncActivities\Data;

final readonly class SyncReport
{
    public function __construct(
        /** New activities kept. */
        public int $added,
        /** Activities whose name or description changed on Garmin. */
        public int $renamed,
        /** Activities whose climbing was corrected on Garmin. */
        public int $climbingCorrected,
        /** Activities the hub had from elsewhere (same start), now linked to their Garmin id. */
        public int $linked,
        /** New activities left for the next run (the run's download limit). */
        public int $leftForLater,
        /** Why the sync stopped early (Garmin unreachable, no key); null when it ran through. */
        public ?string $error,
    ) {
    }

    /** More activities are waiting and Garmin answered: the next batch should come soon. */
    public function catchUp(): bool
    {
        return $this->leftForLater > 0 && $this->error === null;
    }
}
