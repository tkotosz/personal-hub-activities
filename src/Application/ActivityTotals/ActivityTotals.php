<?php

declare(strict_types=1);

namespace App\Application\ActivityTotals;

use App\Application\ActivityTotals\ReadModel\Totals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\ActivityTotals\ReadModel\TotalsRow;
use App\Application\ListActivities\ReadModel\ActivityFilter;

/** Sums (count, distance, time, climbing) by year, month, week or sport: "km ridden this year". */
final readonly class ActivityTotals
{
    public function __construct(private Totals $totals)
    {
    }

    /** @return list<TotalsRow> */
    public function run(ActivityFilter $filter, TotalsGroup $group): array
    {
        return $this->totals->totals($filter, $group);
    }
}
