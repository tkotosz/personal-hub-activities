<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Area;
use App\Domain\Outline;
use App\Domain\Position;
use App\Domain\Town;
use App\Domain\Towns;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

use function Safe\json_encode;

/** The towns in PostgreSQL (tables `towns` and `town_countries`). */
final readonly class DbalTowns implements Towns
{
    /** Few enough that their borders are small beside the memory of the worker. */
    private const int ROWS_AT_ONCE = 200;

    public function __construct(private Connection $db)
    {
    }

    public function refresh(string $country, iterable $towns, DateTimeImmutable $now): void
    {
        $at = $now->format('Y-m-d\TH:i:s.uP');
        $count = 0;
        $rows = [];
        foreach ($towns as $town) {
            $count++;
            // by id: the map may name one twice
            $rows[$town->id] = self::row($town);
            if (count($rows) === self::ROWS_AT_ONCE) {
                $this->keep($country, $rows, $at);
                $rows = [];
            }
        }
        $this->keep($country, $rows, $at);
        $this->db->executeStatement(
            'UPDATE towns SET gone_at = :now WHERE country = :country AND gone_at IS NULL AND seen_at <> :now',
            ['now' => $at, 'country' => $country],
        );
        $this->db->executeStatement(
            'INSERT INTO town_countries (country, towns, refreshed_at) VALUES (?, ?, ?)'
            . ' ON CONFLICT (country) DO UPDATE SET towns = excluded.towns, refreshed_at = excluded.refreshed_at',
            [$country, $count, $at],
        );
    }

    public function refreshedAt(string $country): ?DateTimeImmutable
    {
        $row = $this->db->fetchAssociative('SELECT refreshed_at FROM town_countries WHERE country = ?', [$country]);

        return $row === false ? null : Row::time($row, 'refreshed_at');
    }

    public function countOf(string $country): int
    {
        $row = $this->db->fetchAssociative('SELECT towns FROM town_countries WHERE country = ?', [$country]);

        return $row === false ? 0 : Row::int($row, 'towns');
    }

    public function within(Area $area): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, name, outline, shape, center_latitude, center_longitude FROM towns WHERE gone_at IS NULL'
            . ' AND south <= ? AND north >= ? AND west <= ? AND east >= ? ORDER BY id',
            [$area->north, $area->south, $area->east, $area->west],
        );

        return array_map(static fn (array $row): Town => Town::fromTrusted(
            Row::string($row, 'id'),
            Row::string($row, 'name'),
            Outline::fromTrusted(Rings::read(Row::string($row, 'outline'))),
            Outline::fromTrusted(Rings::read(Row::string($row, 'shape'))),
            $row['center_latitude'] === null ? null : Position::fromTrusted(
                Row::float($row, 'center_latitude'),
                Row::float($row, 'center_longitude'),
            ),
        ), $rows);
    }

    /** @param array<string, array<string, mixed>> $rows */
    private function keep(string $country, array $rows, string $at): void
    {
        if ($rows === []) {
            return;
        }
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO towns
                (id, country, name, south, north, west, east, outline, shape,
                    center_latitude, center_longitude, changed_at, seen_at, gone_at)
            SELECT id, :country, name, south, north, west, east, outline, shape,
                center_latitude, center_longitude, :now::timestamptz, :now::timestamptz, NULL
            FROM jsonb_to_recordset(:rows::jsonb) AS r (id text, name text, south double precision,
                north double precision, west double precision, east double precision, outline jsonb, shape jsonb,
                center_latitude double precision, center_longitude double precision)
            ON CONFLICT (id) DO UPDATE SET country = excluded.country, name = excluded.name,
                south = excluded.south, north = excluded.north, west = excluded.west, east = excluded.east,
                outline = excluded.outline, shape = excluded.shape,
                center_latitude = excluded.center_latitude, center_longitude = excluded.center_longitude,
                seen_at = excluded.seen_at, gone_at = NULL,
                changed_at = CASE
                    WHEN towns.gone_at IS NOT NULL OR towns.outline <> excluded.outline
                        OR towns.center_latitude IS DISTINCT FROM excluded.center_latitude
                        OR towns.center_longitude IS DISTINCT FROM excluded.center_longitude THEN excluded.changed_at
                    ELSE towns.changed_at END
            SQL, ['country' => $country, 'now' => $at, 'rows' => json_encode(array_values($rows))]);
    }

    /** @return array<string, mixed> */
    private static function row(Town $town): array
    {
        $area = $town->outline->area();

        return [
            'id' => $town->id,
            'name' => $town->name,
            'south' => $area->south,
            'north' => $area->north,
            'west' => $area->west,
            'east' => $area->east,
            'outline' => $town->outline->rings,
            'shape' => $town->shape->rings,
            'center_latitude' => $town->center?->latitude,
            'center_longitude' => $town->center?->longitude,
        ];
    }
}
