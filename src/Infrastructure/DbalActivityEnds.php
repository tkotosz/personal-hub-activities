<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityEnds;
use App\Domain\ActivityId;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\TrackEnds;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

use function Safe\json_encode;

/**
 * The ends and the routes in PostgreSQL (table `activity_ends`): a row for each activity read, without
 * ends and with an empty route when it has none. A row without `ended_at` is from before that was kept.
 */
final readonly class DbalActivityEnds implements ActivityEnds
{
    public function __construct(private Connection $db)
    {
    }

    public function due(int $limit): array
    {
        $ids = $this->db->fetchFirstColumn(
            'SELECT a.id FROM activities a LEFT JOIN activity_ends e ON e.activity_id = a.id'
            . ' WHERE a.file_path IS NOT NULL AND e.ended_at IS NULL ORDER BY a.started_at DESC LIMIT ?',
            [$limit],
            [ParameterType::INTEGER],
        );

        return array_map(static fn (mixed $id): ActivityId => ActivityId::fromStored(is_string($id) ? $id : ''), $ids);
    }

    public function record(ActivityId $activity, ?TrackEnds $ends, Route $route, DateTimeImmutable $endedAt): void
    {
        $this->db->executeStatement(
            'INSERT INTO activity_ends (activity_id, start_latitude, start_longitude, end_latitude, end_longitude,'
            . ' route, ended_at) VALUES (?::uuid, ?, ?, ?, ?, ?::jsonb, ?)'
            . ' ON CONFLICT (activity_id) DO UPDATE SET start_latitude = excluded.start_latitude,'
            . ' start_longitude = excluded.start_longitude, end_latitude = excluded.end_latitude,'
            . ' end_longitude = excluded.end_longitude, route = excluded.route, ended_at = excluded.ended_at',
            [
                $activity->asString(),
                $ends?->start->latitude,
                $ends?->start->longitude,
                $ends?->end->latitude,
                $ends?->end->longitude,
                json_encode($route->lines),
                $endedAt->format('Y-m-d\TH:i:s.uP'),
            ],
        );
    }

    public function of(ActivityId $activity): ?TrackEnds
    {
        $row = $this->db->fetchAssociative(
            'SELECT start_latitude, start_longitude, end_latitude, end_longitude FROM activity_ends'
            . ' WHERE activity_id = ?::uuid AND start_latitude IS NOT NULL',
            [$activity->asString()],
        );

        return $row === false ? null : new TrackEnds(
            Position::fromTrusted(Row::float($row, 'start_latitude'), Row::float($row, 'start_longitude')),
            Position::fromTrusted(Row::float($row, 'end_latitude'), Row::float($row, 'end_longitude')),
        );
    }
}
