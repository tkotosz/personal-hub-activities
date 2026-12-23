<?php

declare(strict_types=1);

namespace App\Application\ListSummits\ReadModel;

use DateTimeImmutable;

/** A summit the owner reached, with how often and when. */
final readonly class SummitView
{
    public function __construct(
        public string $id,
        /** peak or pass */
        public string $kind,
        public string $name,
        public ?int $elevationMeters,
        public float $latitude,
        public float $longitude,
        public int $visitCount,
        public DateTimeImmutable $firstVisitAt,
        public DateTimeImmutable $lastVisitAt,
    ) {
    }
}
