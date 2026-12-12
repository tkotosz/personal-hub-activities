<?php

declare(strict_types=1);

namespace App\Application\ListActivities\ReadModel;

/** Activities as the API shows them, newest first. */
interface ActivityViews
{
    /** @param ?string $afterId the last id of the previous page (newest first) */
    public function page(ActivityFilter $filter, int $first, ?string $afterId): ActivityPage;

    public function one(string $id): ?ActivityView;
}
