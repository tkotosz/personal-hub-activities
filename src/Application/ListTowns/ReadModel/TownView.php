<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

use DateTimeImmutable;

/** A town the owner was in, with how often and when. */
final readonly class TownView
{
    public function __construct(
        public string $id,
        public string $name,
        /** The ISO code of its country. */
        public string $country,
        /** @var list<list<float>> its border to draw: rings, each latitude, longitude, latitude, … */
        public array $shape,
        public int $visitCount,
        public DateTimeImmutable $firstVisitAt,
        public DateTimeImmutable $lastVisitAt,
    ) {
    }
}
