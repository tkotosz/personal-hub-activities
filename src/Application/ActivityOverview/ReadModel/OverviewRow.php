<?php

declare(strict_types=1);

namespace App\Application\ActivityOverview\ReadModel;

use App\Domain\TrackEnds;
use DateTimeImmutable;

final readonly class OverviewRow
{
    /**
     * @param ?TrackEnds $ends null without positions, and until the file was read
     * @param ?list<string> $route encoded lines (Route), empty without positions or without a file;
     *     null until the file was read, and when the routes were not asked for
     * @param ?DateTimeImmutable $endedAt with the pauses, which the duration leaves out; null until the file was read
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $sport,
        public DateTimeImmutable $startedAt,
        public int $durationSeconds,
        public float $distanceMeters,
        public ?float $elevationGainMeters,
        public ?TrackEnds $ends,
        public ?array $route,
        /** Whether the owner keeps it off the map of their site. */
        public bool $isOffSite,
        public ?DateTimeImmutable $endedAt,
    ) {
    }
}
