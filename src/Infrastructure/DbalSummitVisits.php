<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\Area;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Position;
use App\Domain\Sport;
use App\Domain\Summits;
use App\Domain\SummitVisit;
use App\Domain\SummitVisits;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/** The visits and the checks in PostgreSQL (tables `summit_visits` and `summit_checks`). */
final readonly class DbalSummitVisits implements SummitVisits
{
    public function __construct(private Connection $db)
    {
    }

    public function due(array $sportsLeftOut, int $limit): array
    {
        $ids = $this->db->fetchFirstColumn(
            'SELECT a.id FROM activities a LEFT JOIN summit_checks c ON c.activity_id = a.id'
            . ' WHERE a.file_path IS NOT NULL AND a.sport NOT IN (:sports)'
            . ' AND NOT starts_with(a.sport, :virtual)'
            . ' AND (c.activity_id IS NULL OR EXISTS (SELECT 1 FROM peaks p WHERE p.gone_at IS NULL'
            . ' AND p.changed_at > c.checked_at AND p.latitude BETWEEN c.south - :margin AND c.north + :margin'
            . ' AND p.longitude BETWEEN c.west - :margin AND c.east + :margin))'
            . ' ORDER BY a.started_at DESC LIMIT :limit',
            // never an empty list, which would leave out every sport
            [
                'sports' => [...$sportsLeftOut, ''],
                'virtual' => Sport::VIRTUAL,
                'margin' => Summits::MARGIN_DEGREES,
                'limit' => $limit,
            ],
            ['sports' => ArrayParameterType::STRING, 'limit' => ParameterType::INTEGER],
        );

        return array_map(static fn (mixed $id): ActivityId => ActivityId::fromStored(is_string($id) ? $id : ''), $ids);
    }

    public function record(ActivityId $activity, ?Area $area, array $visits, DateTimeImmutable $now): void
    {
        $id = $activity->asString();
        $this->db->executeStatement(
            'DELETE FROM summit_visits v USING peaks p'
            . ' WHERE p.id = v.peak_id AND p.gone_at IS NULL AND v.activity_id = ?::uuid',
            [$id],
        );
        foreach ($visits as $visit) {
            $this->db->executeStatement(
                'INSERT INTO summit_visits (activity_id, peak_id, reached_at, distance_meters)'
                . ' VALUES (?::uuid, ?, ?, ?)',
                [$id, $visit->peak->id, $visit->reachedAt->format(DATE_ATOM), $visit->distanceMeters],
            );
        }
        $this->db->executeStatement(
            'INSERT INTO summit_checks (activity_id, checked_at, south, north, west, east)'
            . ' VALUES (?::uuid, ?, ?, ?, ?, ?)'
            . ' ON CONFLICT (activity_id) DO UPDATE SET checked_at = excluded.checked_at, south = excluded.south,'
            . ' north = excluded.north, west = excluded.west, east = excluded.east',
            [$id, $now->format('Y-m-d\TH:i:s.uP'), $area?->south, $area?->north, $area?->west, $area?->east],
        );
    }

    public function forget(ActivityId $activity): void
    {
        $this->db->executeStatement('DELETE FROM summit_visits WHERE activity_id = ?::uuid', [$activity->asString()]);
        $this->db->executeStatement('DELETE FROM summit_checks WHERE activity_id = ?::uuid', [$activity->asString()]);
    }

    public function of(ActivityId $activity): ?array
    {
        $id = $activity->asString();
        if ($this->db->fetchOne('SELECT 1 FROM summit_checks WHERE activity_id = ?::uuid', [$id]) === false) {
            return null;
        }

        return array_map(static fn (array $row): SummitVisit => new SummitVisit(
            Peak::fromTrusted(
                Row::string($row, 'id'),
                PeakKind::from(Row::string($row, 'kind')),
                Row::string($row, 'name'),
                ($row['elevation_meters'] ?? null) === null ? null : Row::int($row, 'elevation_meters'),
                Position::fromTrusted(Row::float($row, 'latitude'), Row::float($row, 'longitude')),
            ),
            Row::time($row, 'reached_at'),
            Row::float($row, 'distance_meters'),
        ), $this->db->fetchAllAssociative(
            'SELECT p.id, p.kind, p.name, p.elevation_meters, p.latitude, p.longitude, v.reached_at, v.distance_meters'
            . ' FROM summit_visits v JOIN peaks p ON p.id = v.peak_id WHERE v.activity_id = ?::uuid'
            . ' ORDER BY v.reached_at, p.id',
            [$id],
        ));
    }

    public function reachedBefore(string $peakId, DateTimeImmutable $at): bool
    {
        return $this->db->fetchOne(
            'SELECT 1 FROM summit_visits WHERE peak_id = ? AND reached_at < ? LIMIT 1',
            [$peakId, $at->format('Y-m-d\TH:i:s.uP')],
        ) !== false;
    }

    public function countReached(array $sports, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $row = $this->db->fetchAssociative(
            'SELECT count(DISTINCT v.peak_id) AS peaks FROM summit_visits v JOIN activities a ON a.id = v.activity_id'
            . ' WHERE a.sport IN (:sports) AND a.started_at BETWEEN :from AND :to',
            [
                'sports' => $sports,
                'from' => $from->format('Y-m-d\TH:i:s.uP'),
                'to' => $to->format('Y-m-d\TH:i:s.uP'),
            ],
            ['sports' => ArrayParameterType::STRING],
        );

        return $row === false ? 0 : Row::int($row, 'peaks');
    }
}
