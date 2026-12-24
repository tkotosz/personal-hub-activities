<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

use DateTimeImmutable;

/** One visit: the town, the activity, and when it reached the town; when none did, when it went inside the border. */
final readonly class TownVisitView
{
    public function __construct(
        public TownView $town,
        public string $activityId,
        public DateTimeImmutable $at,
    ) {
    }
}
