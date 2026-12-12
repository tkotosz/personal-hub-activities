<?php

declare(strict_types=1);

namespace App\Application\ActivityTotals\ReadModel;

use App\Application\ListActivities\ReadModel\ActivityFilter;

interface Totals
{
    /** @return list<TotalsRow> ordered by key (newest period first for time groups) */
    public function totals(ActivityFilter $filter, TotalsGroup $group): array;
}
