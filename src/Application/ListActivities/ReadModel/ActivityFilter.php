<?php

declare(strict_types=1);

namespace App\Application\ListActivities\ReadModel;

use DateTimeImmutable;

final readonly class ActivityFilter
{
    public function __construct(
        public ?DateTimeImmutable $from = null,
        /** Exclusive. */
        public ?DateTimeImmutable $to = null,
        public ?string $sport = null,
    ) {
    }
}
