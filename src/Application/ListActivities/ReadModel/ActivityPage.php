<?php

declare(strict_types=1);

namespace App\Application\ListActivities\ReadModel;

final readonly class ActivityPage
{
    /** @param list<ActivityView> $nodes */
    public function __construct(
        public array $nodes,
        public bool $hasNextPage,
        public int $totalCount,
    ) {
    }
}
