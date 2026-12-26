<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

use DateTimeImmutable;

/** A town an activity reached. */
final readonly class TownVisitView
{
    public function __construct(
        /** The map's id of it, e.g. `relation/123`. */
        public string $townId,
        public string $name,
        /** The ISO code of its country. */
        public string $country,
        public DateTimeImmutable $at,
        /** Whether no activity reached it before. */
        public bool $isFirst,
    ) {
    }
}
