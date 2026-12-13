<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's Garmin account exports (data export ZIPs), uploaded to the hub's files. */
interface GarminExports
{
    /** @throws UnreadableFile when the path is not a Garmin export */
    public function open(string $path): GarminExport;
}
