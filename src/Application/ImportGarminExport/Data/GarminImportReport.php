<?php

declare(strict_types=1);

namespace App\Application\ImportGarminExport\Data;

final readonly class GarminImportReport
{
    public function __construct(
        /** Activities the hub did not have, added with their file. */
        public int $added,
        /** Activities the hub had from elsewhere (a Strava export), now known as Garmin's too. */
        public int $linked,
        /** Activities the hub already had from Garmin: left as they are. */
        public int $known,
        /** Listed activities without a matching file in the export: added without a file. */
        public int $withoutFile,
        /** Why the import did not run (the file is not a Garmin export); null when it ran. */
        public ?string $error,
    ) {
    }
}
