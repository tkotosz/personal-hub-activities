<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A town an activity went through, and when it first went in. */
final readonly class TownVisit
{
    public function __construct(
        public string $townId,
        public string $name,
        public DateTimeImmutable $enteredAt,
    ) {
    }
}
