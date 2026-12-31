<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ActivityOverview\ReadModel\Overview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Domain\ActivityId;
use App\Domain\Position;
use App\Domain\TrackEnds;
use Doctrine\DBAL\Connection;

/** Every activity with its ends and route (tables `activities`, `activity_ends`), in one statement. */
final readonly class DbalOverview implements Overview
{
    private const string COLUMNS = 'a.id, a.name, a.sport, a.started_at, a.duration_seconds, a.distance_meters,'
        . ' a.elevation_gain_meters, a.is_off_site,'
        . ' e.start_latitude, e.start_longitude, e.end_latitude, e.end_longitude,'
        // an activity without a file is never read: there is only its duration
        . ' CASE WHEN a.file_path IS NULL THEN a.started_at + make_interval(secs => a.duration_seconds)'
        . ' ELSE e.ended_at END AS ended_at';
    /** An activity without a file is never read: it has no route, for good. */
    private const string ROUTE = "CASE WHEN a.file_path IS NULL THEN '[]'::jsonb ELSE e.route END AS route";
    private const string TABLES = ' FROM activities a LEFT JOIN activity_ends e ON e.activity_id = a.id';

    public function __construct(private Connection $db)
    {
    }

    public function all(bool $withRoutes): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ($withRoutes ? ', ' . self::ROUTE : '') . self::TABLES
            . ' ORDER BY a.started_at DESC, a.id DESC',
        );

        return array_map(self::row(...), $rows);
    }

    public function routeOf(ActivityId $id): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT ' . self::ROUTE . self::TABLES . ' WHERE a.id = ?::uuid',
            [$id->asString()],
        );

        return $row === false ? null : Row::nullableTexts($row, 'route');
    }

    /** @param array<string, mixed> $row */
    private static function row(array $row): OverviewRow
    {
        return new OverviewRow(
            Row::string($row, 'id'),
            Row::string($row, 'name'),
            Row::string($row, 'sport'),
            Row::time($row, 'started_at'),
            Row::int($row, 'duration_seconds'),
            Row::float($row, 'distance_meters'),
            Row::nullableFloat($row, 'elevation_gain_meters'),
            Row::nullableFloat($row, 'start_latitude') === null ? null : new TrackEnds(
                Position::fromTrusted(Row::float($row, 'start_latitude'), Row::float($row, 'start_longitude')),
                Position::fromTrusted(Row::float($row, 'end_latitude'), Row::float($row, 'end_longitude')),
            ),
            Row::nullableTexts($row, 'route'),
            Row::bool($row, 'is_off_site'),
            Row::nullableTime($row, 'ended_at'),
        );
    }
}
