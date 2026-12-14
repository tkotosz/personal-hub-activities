<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One copy of an activity in a target's list (a Ride with GPS trip): its id there and when it
 * started. Held in memory for matching only; the hub keeps nothing but the id (ExternalIds).
 */
final readonly class ListedCopy
{
    public function __construct(
        public string $externalId,
        public DateTimeImmutable $startedAt,
    ) {
    }
}
