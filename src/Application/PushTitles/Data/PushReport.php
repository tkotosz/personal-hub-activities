<?php

declare(strict_types=1);

namespace App\Application\PushTitles\Data;

final readonly class PushReport
{
    public function __construct(
        public int $pushed,
        public int $notThereYet,
        /** Dropped: the target's copy was still not there a day after the activity started. */
        public int $givenUp,
        /** Dropped: the copy the hub knew is gone from the target; its id is forgotten. */
        public int $gone,
        public int $failed,
    ) {
    }
}
