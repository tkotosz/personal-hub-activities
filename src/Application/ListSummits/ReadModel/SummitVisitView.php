<?php

declare(strict_types=1);

namespace App\Application\ListSummits\ReadModel;

use DateTimeImmutable;

/** One visit: the summit, the activity that reached it, when, and how close it came. */
final readonly class SummitVisitView
{
    public function __construct(
        public SummitView $summit,
        public string $activityId,
        public DateTimeImmutable $reachedAt,
        public float $distanceMeters,
    ) {
    }
}
