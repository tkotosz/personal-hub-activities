<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListSummits\ReadModel\PeakCountryView;
use App\Application\ListSummits\ReadModel\PeakView;
use App\Application\ListSummits\ReadModel\SummitView;
use App\Application\ListSummits\ReadModel\SummitViews;
use App\Application\ListSummits\ReadModel\SummitVisitView;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Position;
use Doctrine\DBAL\Connection;

use function Safe\preg_match;

final readonly class DbalSummitViews implements SummitViews
{
    /** The peaks reached, each with its visits counted. */
    private const string SUMMITS = 'SELECT p.id, p.kind, p.name, p.elevation_meters, p.latitude, p.longitude,'
        . ' count(*) AS visit_count, min(v.reached_at) AS first_visit_at, max(v.reached_at) AS last_visit_at'
        . ' FROM peaks p JOIN summit_visits v ON v.peak_id = p.id GROUP BY p.id';

    /** How far around an activity a known peak has to be, in degrees (about 50 km). */
    private const float AROUND_DEGREES = 0.5;

    public function __construct(private Connection $db)
    {
    }

    public function all(): array
    {
        return array_map(
            self::summit(...),
            $this->db->fetchAllAssociative(self::SUMMITS . ' ORDER BY first_visit_at DESC, p.id'),
        );
    }

    public function peaksOf(string $country): array
    {
        // one row at a time: a large country has tens of thousands
        $rows = $this->db->iterateAssociative(
            'SELECT p.id, p.name, p.elevation_meters, p.latitude, p.longitude,'
            . ' EXISTS (SELECT 1 FROM summit_visits v WHERE v.peak_id = p.id) AS is_reached'
            . ' FROM peaks p JOIN country_peaks c ON c.peak_id = p.id'
            . ' WHERE c.country = ? AND p.kind = ? AND p.gone_at IS NULL ORDER BY p.id',
            [$country, PeakKind::Peak->value],
        );
        $peaks = [];
        foreach ($rows as $row) {
            $peaks[] = new PeakView(Peak::fromTrusted(
                Row::string($row, 'id'),
                PeakKind::Peak,
                Row::string($row, 'name'),
                ($row['elevation_meters'] ?? null) === null ? null : Row::int($row, 'elevation_meters'),
                Position::fromTrusted(Row::float($row, 'latitude'), Row::float($row, 'longitude')),
            ), $row['is_reached'] === true);
        }

        return $peaks;
    }

    public function ofActivity(string $activityId): array
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $activityId) !== 1) {
            return [];
        }

        return $this->visits('w.activity_id = ?::uuid ORDER BY w.reached_at, s.id', $activityId);
    }

    public function toSummit(string $summitId): array
    {
        return $this->visits('s.id = ? ORDER BY w.reached_at DESC', $summitId);
    }

    public function countries(): array
    {
        return array_map(static fn (array $row): PeakCountryView => new PeakCountryView(
            Row::string($row, 'country'),
            Row::int($row, 'peaks'),
            Row::time($row, 'refreshed_at'),
        ), $this->db->fetchAllAssociative('SELECT * FROM peak_countries ORDER BY country'));
    }

    public function withoutPeaksAround(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT a.id FROM summit_checks c JOIN activities a ON a.id = c.activity_id'
            . ' WHERE c.south IS NOT NULL AND NOT EXISTS (SELECT 1 FROM peaks p WHERE p.gone_at IS NULL'
            . ' AND p.latitude BETWEEN c.south - :around AND c.north + :around'
            . ' AND p.longitude BETWEEN c.west - :around AND c.east + :around)'
            . ' ORDER BY a.started_at DESC',
            ['around' => self::AROUND_DEGREES],
        );

        return array_map(static fn (array $row): string => Row::string($row, 'id'), $rows);
    }

    /** @return list<SummitVisitView> */
    private function visits(string $where, string $param): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT s.*, w.activity_id, w.reached_at, w.distance_meters'
            . ' FROM summit_visits w JOIN (' . self::SUMMITS . ') s ON s.id = w.peak_id WHERE ' . $where,
            [$param],
        );

        return array_map(static fn (array $row): SummitVisitView => new SummitVisitView(
            self::summit($row),
            Row::string($row, 'activity_id'),
            Row::time($row, 'reached_at'),
            Row::float($row, 'distance_meters'),
        ), $rows);
    }

    /** @param array<string, mixed> $row */
    private static function summit(array $row): SummitView
    {
        return new SummitView(
            Row::string($row, 'id'),
            Row::string($row, 'kind'),
            Row::string($row, 'name'),
            ($row['elevation_meters'] ?? null) === null ? null : Row::int($row, 'elevation_meters'),
            Row::float($row, 'latitude'),
            Row::float($row, 'longitude'),
            Row::int($row, 'visit_count'),
            Row::time($row, 'first_visit_at'),
            Row::time($row, 'last_visit_at'),
        );
    }
}
