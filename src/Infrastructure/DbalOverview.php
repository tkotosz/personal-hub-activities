<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ActivityOverview\ReadModel\Overview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Domain\ActivityId;
use App\Domain\Position;
use App\Domain\TrackEnds;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;

/** Every activity with its ends and route (tables `activities`, `activity_ends`), in one statement. */
final readonly class DbalOverview implements Overview
{
    private const string COLUMNS = 'a.id, a.name, a.sport, a.started_at, a.duration_seconds, a.distance_meters,'
        . ' a.elevation_gain_meters, e.start_latitude, e.start_longitude, e.end_latitude, e.end_longitude';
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
        $route = $row === false ? null : Row::nullableString($row, 'route');

        return $route === null ? null : self::lines($route);
    }

    /** @param array<string, mixed> $row */
    private static function row(array $row): OverviewRow
    {
        $route = Row::nullableString($row, 'route');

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
            $route === null ? null : self::lines($route),
        );
    }

    /** @return list<string> */
    private static function lines(string $json): array
    {
        try {
            $lines = json_decode($json, true);
        } catch (JsonException $e) {
            throw new RuntimeException('The route is not JSON.', 0, $e);
        }
        $read = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            if (!is_string($line)) {
                throw new RuntimeException('The route holds something that is not a line.');
            }
            $read[] = $line;
        }

        return $read;
    }
}
