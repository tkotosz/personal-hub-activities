<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use App\Domain\Sky;
use App\Domain\Sport;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The weather in PostgreSQL (table `activity_weather`): a row for each activity looked up, without
 * values when none is known; `retry_at` is set while it has to be asked (again), which leaves the
 * values known so far.
 */
final readonly class DbalActivityWeathers implements ActivityWeathers
{
    public function __construct(private Connection $db)
    {
    }

    public function due(DateTimeImmutable $now, int $limit): array
    {
        $ids = $this->db->fetchFirstColumn(
            'SELECT a.id FROM activities a LEFT JOIN activity_weather w ON w.activity_id = a.id'
            . ' WHERE a.file_path IS NOT NULL AND NOT starts_with(a.sport, :virtual)'
            . ' AND (w.activity_id IS NULL OR w.retry_at <= :now)'
            . ' ORDER BY a.started_at DESC LIMIT :limit',
            ['virtual' => Sport::VIRTUAL, 'now' => $now->format(DATE_ATOM), 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return array_map(static fn (mixed $id): ActivityId => ActivityId::fromStored(is_string($id) ? $id : ''), $ids);
    }

    public function record(ActivityId $activity, ?ActivityWeather $weather): void
    {
        $this->db->executeStatement(
            'INSERT INTO activity_weather (activity_id, looked_up_at, temperature, lowest, highest, feels_like, wind,'
            . ' gusts, wind_direction, sky, daylight) VALUES (?::uuid, now(), ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            . ' ON CONFLICT (activity_id) DO UPDATE SET looked_up_at = excluded.looked_up_at, retry_at = NULL,'
            . ' temperature = excluded.temperature, lowest = excluded.lowest, highest = excluded.highest,'
            . ' feels_like = excluded.feels_like, wind = excluded.wind, gusts = excluded.gusts,'
            . ' wind_direction = excluded.wind_direction, sky = excluded.sky, daylight = excluded.daylight',
            [
                $activity->asString(),
                $weather?->temperature,
                $weather?->lowest,
                $weather?->highest,
                $weather?->feelsLike,
                $weather?->wind,
                $weather?->gusts,
                $weather?->windDirection,
                $weather?->sky->value,
                $weather?->daylight,
            ],
            [9 => ParameterType::BOOLEAN],
        );
    }

    public function retryAfter(ActivityId $activity, DateTimeImmutable $next): void
    {
        $this->db->executeStatement(
            'INSERT INTO activity_weather (activity_id, looked_up_at, retry_at) VALUES (?::uuid, now(), ?)'
            . ' ON CONFLICT (activity_id) DO UPDATE SET looked_up_at = excluded.looked_up_at,'
            . ' retry_at = excluded.retry_at',
            [$activity->asString(), $next->format(DATE_ATOM)],
        );
    }

    public function forget(ActivityId $activity): void
    {
        $this->db->executeStatement(
            'DELETE FROM activity_weather WHERE activity_id = ?::uuid',
            [$activity->asString()],
        );
    }

    public function of(ActivityId $activity): ?ActivityWeather
    {
        $row = $this->db->fetchAssociative(
            'SELECT * FROM activity_weather WHERE activity_id = ?::uuid AND temperature IS NOT NULL',
            [$activity->asString()],
        );

        return $row === false ? null : new ActivityWeather(
            Row::float($row, 'temperature'),
            Row::float($row, 'lowest'),
            Row::float($row, 'highest'),
            Row::float($row, 'feels_like'),
            Row::float($row, 'wind'),
            Row::float($row, 'gusts'),
            Row::int($row, 'wind_direction'),
            // null until it is looked up once more: the weather was kept without it at first
            is_string($row['sky']) ? Sky::from($row['sky']) : Sky::Unknown,
            $row['daylight'] !== false,
        );
    }
}
