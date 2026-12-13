<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A line of an export's `activities.csv`. */
final readonly class StravaExportRow
{
    public function __construct(
        public string $stravaId,
        public DateTimeImmutable $startedAt,
        public ActivityName $name,
        public Description $description,
        /** Strava's activity type, as written (`Ride`, `Run`, …). */
        public string $type,
        /** The file inside the export (`activities/123.fit.gz`); null when it has none. */
        public ?string $fileName,
        /** The numbers Strava shows for it; null where the line has none. */
        public ?int $elapsedSeconds,
        public ?float $distanceMeters,
        public ?float $elevationGainMeters,
    ) {
    }
}
