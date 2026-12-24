<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

use DateTimeImmutable;

/** A country whose towns the hub knows. */
final readonly class TownCountryView
{
    public function __construct(
        /** Its ISO code. */
        public string $country,
        public int $towns,
        public DateTimeImmutable $refreshedAt,
    ) {
    }
}
