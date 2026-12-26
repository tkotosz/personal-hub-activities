<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Application\ListTowns\ReadModel\TownVisitView;
use Doctrine\DBAL\Connection;

use function Safe\preg_match;

final readonly class DbalTownViews implements TownViews
{
    public function __construct(private Connection $db)
    {
    }

    public function ofActivity(string $activityId): array
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $activityId) !== 1) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(
            'SELECT t.id, t.name, t.country, v.reached_at, NOT EXISTS (SELECT 1 FROM town_visits e'
            . ' WHERE e.town_id = v.town_id AND e.reached_at < v.reached_at) AS is_first'
            . ' FROM town_visits v JOIN towns t ON t.id = v.town_id'
            . ' WHERE v.activity_id = ?::uuid AND v.reached_at IS NOT NULL ORDER BY v.reached_at, t.id',
            [$activityId],
        );

        return array_map(static fn (array $row): TownVisitView => new TownVisitView(
            Row::string($row, 'id'),
            Row::string($row, 'name'),
            Row::string($row, 'country'),
            Row::time($row, 'reached_at'),
            $row['is_first'] === true,
        ), $rows);
    }

    public function countries(): array
    {
        return array_map(static fn (array $row): TownCountryView => new TownCountryView(
            Row::string($row, 'country'),
            Row::int($row, 'towns'),
            Row::time($row, 'refreshed_at'),
        ), $this->db->fetchAllAssociative('SELECT * FROM town_countries ORDER BY country'));
    }
}
