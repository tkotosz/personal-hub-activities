<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

use DateTimeImmutable;

/**
 * A town the owner was in, with how often and when: the activities that reached it. When none did, those
 * that only went inside its border.
 */
final readonly class TownView
{
    public function __construct(
        public string $id,
        public string $name,
        /** The ISO code of its country. */
        public string $country,
        /** Whether any activity reached it. */
        public bool $isCollected,
        /** @var list<list<float>> its border to draw: rings, each latitude, longitude, latitude, … */
        public array $shape,
        public int $visitCount,
        public DateTimeImmutable $firstVisitAt,
        public DateTimeImmutable $lastVisitAt,
    ) {
    }
}
