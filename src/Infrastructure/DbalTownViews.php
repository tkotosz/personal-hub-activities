<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Application\ListTowns\ReadModel\TownVisitView;
use Doctrine\DBAL\Connection;

use function Safe\preg_match;

final readonly class DbalTownViews implements TownViews
{
    /** The towns the owner was in, each with its visits counted. */
    private const string TOWNS = 'SELECT t.id, t.name, t.country, t.shape, v.visit_count, v.first_visit_at,'
        . ' v.last_visit_at FROM towns t JOIN (SELECT town_id, count(*) AS visit_count,'
        . ' min(entered_at) AS first_visit_at, max(entered_at) AS last_visit_at'
        . ' FROM town_visits GROUP BY town_id) v ON v.town_id = t.id';

    public function __construct(private Connection $db)
    {
    }

    public function all(): array
    {
        return array_map(
            self::town(...),
            $this->db->fetchAllAssociative(self::TOWNS . ' ORDER BY v.first_visit_at DESC, t.id'),
        );
    }

    public function one(string $townId): ?TownView
    {
        $row = $this->db->fetchAssociative(self::TOWNS . ' WHERE t.id = ?', [$townId]);

        return $row === false ? null : self::town($row);
    }

    public function ofActivity(string $activityId): array
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $activityId) !== 1) {
            return [];
        }

        return $this->visits('w.activity_id = ?::uuid ORDER BY w.entered_at, s.id', $activityId);
    }

    public function toTown(string $townId): array
    {
        return $this->visits('s.id = ? ORDER BY w.entered_at DESC', $townId);
    }

    public function countries(): array
    {
        return array_map(static fn (array $row): TownCountryView => new TownCountryView(
            Row::string($row, 'country'),
            Row::int($row, 'towns'),
            Row::time($row, 'refreshed_at'),
        ), $this->db->fetchAllAssociative('SELECT * FROM town_countries ORDER BY country'));
    }

    /** @return list<TownVisitView> */
    private function visits(string $where, string $param): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT s.*, w.activity_id, w.entered_at'
            . ' FROM town_visits w JOIN (' . self::TOWNS . ') s ON s.id = w.town_id WHERE ' . $where,
            [$param],
        );

        return array_map(static fn (array $row): TownVisitView => new TownVisitView(
            self::town($row),
            Row::string($row, 'activity_id'),
            Row::time($row, 'entered_at'),
        ), $rows);
    }

    /** @param array<string, mixed> $row */
    private static function town(array $row): TownView
    {
        return new TownView(
            Row::string($row, 'id'),
            Row::string($row, 'name'),
            Row::string($row, 'country'),
            Rings::read(Row::string($row, 'shape')),
            Row::int($row, 'visit_count'),
            Row::time($row, 'first_visit_at'),
            Row::time($row, 'last_visit_at'),
        );
    }
}
