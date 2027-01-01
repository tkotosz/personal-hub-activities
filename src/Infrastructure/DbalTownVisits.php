<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\Area;
use App\Domain\Sport;
use App\Domain\TownVisit;
use App\Domain\TownVisits;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/** The visits and the checks in PostgreSQL (tables `town_visits` and `town_checks`). */
final readonly class DbalTownVisits implements TownVisits
{
    private const string TIME = 'Y-m-d\TH:i:s.uP';

    public function __construct(private Connection $db)
    {
    }

    public function due(array $sportsLeftOut, int $limit): array
    {
        $ids = $this->db->fetchFirstColumn(
            'SELECT a.id FROM activities a LEFT JOIN town_checks c ON c.activity_id = a.id'
            . ' WHERE a.file_path IS NOT NULL AND a.sport NOT IN (:sports)'
            . ' AND NOT starts_with(a.sport, :virtual)'
            . ' AND (c.activity_id IS NULL OR EXISTS (SELECT 1 FROM towns t WHERE t.gone_at IS NULL'
            . ' AND t.changed_at > c.checked_at AND t.south <= c.north AND t.north >= c.south'
            . ' AND t.west <= c.east AND t.east >= c.west))'
            . ' ORDER BY a.started_at DESC LIMIT :limit',
            // never an empty list, which would leave out every sport
            ['sports' => [...$sportsLeftOut, ''], 'virtual' => Sport::VIRTUAL, 'limit' => $limit],
            ['sports' => ArrayParameterType::STRING, 'limit' => ParameterType::INTEGER],
        );

        return array_map(static fn (mixed $id): ActivityId => ActivityId::fromStored(is_string($id) ? $id : ''), $ids);
    }

    public function checkedUntil(DateTimeImmutable $at, array $sportsLeftOut): bool
    {
        return $this->db->fetchOne(
            'SELECT 1 FROM activities a LEFT JOIN town_checks c ON c.activity_id = a.id'
            . ' WHERE c.activity_id IS NULL AND a.file_path IS NOT NULL AND a.sport NOT IN (:sports)'
            . ' AND NOT starts_with(a.sport, :virtual)'
            . ' AND a.started_at <= :at LIMIT 1',
            ['sports' => [...$sportsLeftOut, ''], 'virtual' => Sport::VIRTUAL, 'at' => $at->format(self::TIME)],
            ['sports' => ArrayParameterType::STRING],
        ) === false;
    }

    public function record(ActivityId $activity, ?Area $area, array $visits, DateTimeImmutable $now): void
    {
        $id = $activity->asString();
        $this->db->executeStatement(
            'DELETE FROM town_visits v USING towns t'
            . ' WHERE t.id = v.town_id AND t.gone_at IS NULL AND v.activity_id = ?::uuid',
            [$id],
        );
        foreach ($visits as $visit) {
            $this->db->executeStatement(
                'INSERT INTO town_visits (activity_id, town_id, entered_at, reached_at) VALUES (?::uuid, ?, ?, ?)',
                [$id, $visit->townId, $visit->enteredAt->format(DATE_ATOM), $visit->reachedAt?->format(DATE_ATOM)],
            );
        }
        $this->db->executeStatement(
            'INSERT INTO town_checks (activity_id, checked_at, south, north, west, east)'
            . ' VALUES (?::uuid, ?, ?, ?, ?, ?)'
            . ' ON CONFLICT (activity_id) DO UPDATE SET checked_at = excluded.checked_at, south = excluded.south,'
            . ' north = excluded.north, west = excluded.west, east = excluded.east',
            [$id, $now->format(self::TIME), $area?->south, $area?->north, $area?->west, $area?->east],
        );
    }

    public function forget(ActivityId $activity): void
    {
        $this->db->executeStatement('DELETE FROM town_visits WHERE activity_id = ?::uuid', [$activity->asString()]);
        $this->db->executeStatement('DELETE FROM town_checks WHERE activity_id = ?::uuid', [$activity->asString()]);
    }

    public function of(ActivityId $activity): ?array
    {
        $id = $activity->asString();
        if ($this->db->fetchOne('SELECT 1 FROM town_checks WHERE activity_id = ?::uuid', [$id]) === false) {
            return null;
        }

        return array_map(static fn (array $row): TownVisit => new TownVisit(
            Row::string($row, 'id'),
            Row::string($row, 'name'),
            Row::time($row, 'entered_at'),
            Row::nullableTime($row, 'reached_at'),
        ), $this->db->fetchAllAssociative(
            'SELECT t.id, t.name, v.entered_at, v.reached_at FROM town_visits v JOIN towns t ON t.id = v.town_id'
            . ' WHERE v.activity_id = ?::uuid ORDER BY v.entered_at, t.id',
            [$id],
        ));
    }

    public function reachedBefore(string $townId, DateTimeImmutable $at): bool
    {
        return $this->db->fetchOne(
            'SELECT 1 FROM town_visits WHERE town_id = ? AND reached_at < ? LIMIT 1',
            [$townId, $at->format(self::TIME)],
        ) !== false;
    }

    public function countReached(array $sports, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $row = $this->db->fetchAssociative(
            'SELECT count(DISTINCT v.town_id) AS towns FROM town_visits v JOIN activities a ON a.id = v.activity_id'
            . ' WHERE v.reached_at IS NOT NULL AND a.sport IN (:sports) AND a.started_at BETWEEN :from AND :to',
            ['sports' => $sports, 'from' => $from->format(self::TIME), 'to' => $to->format(self::TIME)],
            ['sports' => ArrayParameterType::STRING],
        );

        return $row === false ? 0 : Row::int($row, 'towns');
    }
}
