<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListActivities\ReadModel\ActivityFilter;
use DateTimeZone;

final class DbalFilter
{
    private function __construct()
    {
    }

    /** @return array{string, list<string>} a WHERE clause and its parameters */
    public static function where(ActivityFilter $filter): array
    {
        $where = ['true'];
        $params = [];
        if ($filter->from !== null) {
            $where[] = 'started_at >= ?::timestamptz';
            $params[] = $filter->from->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP');
        }
        if ($filter->to !== null) {
            $where[] = 'started_at < ?::timestamptz';
            $params[] = $filter->to->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP');
        }
        if ($filter->sport !== null) {
            $where[] = 'sport = ?';
            $params[] = strtolower($filter->sport);
        }

        return [implode(' AND ', $where), $params];
    }
}
