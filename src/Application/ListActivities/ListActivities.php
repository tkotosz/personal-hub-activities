<?php

declare(strict_types=1);

namespace App\Application\ListActivities;

use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityPage;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListActivities\ReadModel\ActivityViews;

/** Lists the activities, newest first, a page at a time; or shows one. */
final readonly class ListActivities
{
    public const int MAX_PAGE = 100;

    public function __construct(private ActivityViews $views)
    {
    }

    public function page(ActivityFilter $filter, ?int $first, ?string $afterId): ActivityPage
    {
        return $this->views->page($filter, max(1, min($first ?? 20, self::MAX_PAGE)), $afterId);
    }

    public function one(string $id): ?ActivityView
    {
        return $this->views->one($id);
    }
}
