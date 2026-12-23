<?php

declare(strict_types=1);

namespace App\Application\ListSummits\ReadModel;

use DateTimeImmutable;

/** A country whose peaks the hub knows. */
final readonly class PeakCountryView
{
    public function __construct(
        /** Its ISO code. */
        public string $country,
        public int $peaks,
        public DateTimeImmutable $refreshedAt,
    ) {
    }
}
