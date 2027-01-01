<?php

declare(strict_types=1);

namespace App\Application\ListActivities\ReadModel;

use DateTimeImmutable;

/** An activity as the API shows it. */
final readonly class ActivityView
{
    public function __construct(
        public string $id,
        public string $source,
        public ?string $garminId,
        public string $sport,
        public DateTimeImmutable $startedAt,
        public int $durationSeconds,
        public float $distanceMeters,
        public ?float $elevationGainMeters,
        public string $name,
        public string $description,
        public ?string $filePath,
        /** Strava's activity id, when the hub knows it. */
        public ?string $stravaId = null,
        /** Ride with GPS's trip id, when the hub knows it. */
        public ?string $rideWithGpsId = null,
        /** Whether the owner keeps it off the map of their site. */
        public bool $isOffSite = false,
    ) {
    }
}
