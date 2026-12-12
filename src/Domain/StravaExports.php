<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's Strava account exports (bulk export ZIPs), uploaded to the hub's files. */
interface StravaExports
{
    /** @throws UnreadableFile when the path is not a Strava export */
    public function open(string $path): StravaExport;
}
