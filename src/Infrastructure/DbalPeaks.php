<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Area;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Peaks;
use App\Domain\Position;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

use function Safe\json_encode;

/** The peaks in PostgreSQL (tables `peaks`, `country_peaks` and `peak_countries`). */
final readonly class DbalPeaks implements Peaks
{
    private const int ROWS_AT_ONCE = 1000;

    public function __construct(private Connection $db)
    {
    }

    public function refresh(string $country, array $peaks, DateTimeImmutable $now): void
    {
        $at = $now->format('Y-m-d\TH:i:s.uP');
        foreach (array_chunk($peaks, self::ROWS_AT_ONCE) as $some) {
            $rows = json_encode(array_map(static fn (Peak $p): array => [
                'id' => $p->id,
                'kind' => $p->kind->value,
                'name' => $p->name,
                'elevation_meters' => $p->elevationMeters,
                'latitude' => $p->position->latitude,
                'longitude' => $p->position->longitude,
            ], $some));
            $this->db->executeStatement(<<<'SQL'
                INSERT INTO peaks
                    (id, kind, name, elevation_meters, latitude, longitude, changed_at, seen_at, gone_at)
                SELECT id, kind, name, elevation_meters, latitude, longitude, :now::timestamptz,
                    :now::timestamptz, NULL
                FROM jsonb_to_recordset(:rows::jsonb) AS r (id text, kind text, name text, elevation_meters integer,
                    latitude double precision, longitude double precision)
                ON CONFLICT (id) DO UPDATE SET kind = excluded.kind,
                    name = excluded.name, elevation_meters = excluded.elevation_meters,
                    latitude = excluded.latitude, longitude = excluded.longitude, seen_at = excluded.seen_at,
                    gone_at = NULL,
                    changed_at = CASE
                        WHEN peaks.gone_at IS NOT NULL OR peaks.latitude <> excluded.latitude
                            OR peaks.longitude <> excluded.longitude THEN excluded.changed_at
                        ELSE peaks.changed_at END
                SQL, ['now' => $at, 'rows' => $rows]);
        }
        // A peak on a border is in the list of both countries, and only gone when none has it any more.
        $ids = json_encode(array_map(static fn (Peak $p): string => $p->id, $peaks));
        $this->db->executeStatement('DELETE FROM country_peaks WHERE country = ?', [$country]);
        $this->db->executeStatement(
            'INSERT INTO country_peaks (country, peak_id)'
            . ' SELECT DISTINCT ?, id FROM jsonb_array_elements_text(?::jsonb) AS id',
            [$country, $ids],
        );
        $this->db->executeStatement(
            'UPDATE peaks p SET gone_at = ? WHERE gone_at IS NULL'
            . ' AND NOT EXISTS (SELECT 1 FROM country_peaks c WHERE c.peak_id = p.id)',
            [$at],
        );
        $this->db->executeStatement(
            'INSERT INTO peak_countries (country, peaks, refreshed_at) VALUES (?, ?, ?)'
            . ' ON CONFLICT (country) DO UPDATE SET peaks = excluded.peaks, refreshed_at = excluded.refreshed_at',
            [$country, count($peaks), $at],
        );
    }

    public function refreshedAt(string $country): ?DateTimeImmutable
    {
        $row = $this->db->fetchAssociative('SELECT refreshed_at FROM peak_countries WHERE country = ?', [$country]);

        return $row === false ? null : Row::time($row, 'refreshed_at');
    }

    public function countOf(string $country): int
    {
        $row = $this->db->fetchAssociative('SELECT peaks FROM peak_countries WHERE country = ?', [$country]);

        return $row === false ? 0 : Row::int($row, 'peaks');
    }

    public function within(Area $area): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM peaks WHERE gone_at IS NULL AND latitude BETWEEN ? AND ? AND longitude BETWEEN ? AND ?'
            . ' ORDER BY id',
            [$area->south, $area->north, $area->west, $area->east],
        );

        return array_map(self::peak(...), $rows);
    }

    /** @param array<string, mixed> $row */
    private static function peak(array $row): Peak
    {
        return Peak::fromTrusted(
            Row::string($row, 'id'),
            PeakKind::from(Row::string($row, 'kind')),
            Row::string($row, 'name'),
            ($row['elevation_meters'] ?? null) === null ? null : Row::int($row, 'elevation_meters'),
            Position::fromTrusted(Row::float($row, 'latitude'), Row::float($row, 'longitude')),
        );
    }
}
