<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport\Data;

final readonly class ImportReport
{
    public function __construct(
        /** Activities already in the hub that took the export's name. */
        public int $named,
        /** Activities the hub did not have, added from the export's FIT files. */
        public int $added,
        /** Lines left alone: renamed since, no FIT file, or a file that could not be read. */
        public int $skipped,
        public ?string $error,
    ) {
    }
}
