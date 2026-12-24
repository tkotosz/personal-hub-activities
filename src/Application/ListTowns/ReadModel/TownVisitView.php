<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

use DateTimeImmutable;

/** One visit: the town, the activity that went through it, and when it first went in. */
final readonly class TownVisitView
{
    public function __construct(
        public TownView $town,
        public string $activityId,
        public DateTimeImmutable $enteredAt,
    ) {
    }
}
