<?php

declare(strict_types=1);

namespace App\Application\ActivityTotals\ReadModel;

enum TotalsGroup: string
{
    case Year = 'year';
    case Month = 'month';
    case Week = 'week';
    case Sport = 'sport';
    case All = 'all';
}
