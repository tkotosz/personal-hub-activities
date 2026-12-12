<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ActivityTotals\ReadModel\Totals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\ActivityTotals\ReadModel\TotalsRow;
use App\Application\ListActivities\ReadModel\ActivityFilter;
use Doctrine\DBAL\Connection;

final readonly class DbalTotals implements Totals
{
    public function __construct(private Connection $db)
    {
    }

    public function totals(ActivityFilter $filter, TotalsGroup $group): array
    {
        $utc = "started_at AT TIME ZONE 'UTC'";
        [$key, $order] = match ($group) {
            TotalsGroup::Year => ["to_char($utc, 'YYYY')", 'key DESC'],
            TotalsGroup::Month => ["to_char($utc, 'YYYY-MM')", 'key DESC'],
            TotalsGroup::Week => ["to_char($utc, 'IYYY-\"W\"IW')", 'key DESC'],
            TotalsGroup::Sport => ['sport', 'key'],
            TotalsGroup::All => ["'all'", 'key'],
        };
        [$where, $params] = DbalFilter::where($filter);
        $rows = $this->db->fetchAllAssociative(
            "SELECT $key AS key, count(*) AS count, sum(distance_meters) AS distance,"
            . ' sum(duration_seconds) AS duration, coalesce(sum(elevation_gain_meters), 0) AS elevation'
            . " FROM activities WHERE $where GROUP BY 1 ORDER BY $order",
            $params,
        );

        return array_map(static fn (array $row): TotalsRow => new TotalsRow(
            Row::string($row, 'key'),
            Row::int($row, 'count'),
            Row::float($row, 'distance'),
            Row::int($row, 'duration'),
            Row::float($row, 'elevation'),
        ), $rows);
    }
}
