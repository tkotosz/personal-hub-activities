<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\SiteLines;
use App\Domain\SiteRoutes;
use App\Domain\SiteRoutesStatus;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use RuntimeException;

use function Safe\json_encode;

/** The routes on the owner's site in PostgreSQL (the one row of the table `site_routes`). */
final readonly class DbalSiteRoutes implements SiteRoutes
{
    public function __construct(private Connection $db)
    {
    }

    public function lock(): bool
    {
        return Row::bool($this->row('is_shown', ' FOR UPDATE'), 'is_shown');
    }

    public function show(): void
    {
        $this->db->executeStatement("UPDATE site_routes SET is_shown = true, lines = '[]' WHERE NOT is_shown");
    }

    public function hide(): void
    {
        $this->db->executeStatement(
            'UPDATE site_routes SET is_shown = false, lines = NULL, route_count = 0, renewed_at = NULL WHERE is_shown',
        );
    }

    public function write(SiteLines $lines, DateTimeImmutable $at): bool
    {
        return $this->db->executeStatement(
            'UPDATE site_routes SET lines = new.lines, route_count = new.route_count, renewed_at = ?::timestamptz'
            . ' FROM (SELECT ?::jsonb AS lines, ?::integer AS route_count) new'
            . ' WHERE is_shown AND (site_routes.lines <> new.lines OR site_routes.route_count <> new.route_count'
            . ' OR renewed_at IS NULL)',
            [$at->format(DATE_ATOM), json_encode($lines->lines), $lines->routeCount],
        ) === 1;
    }

    public function status(): SiteRoutesStatus
    {
        $row = $this->row('is_shown, route_count, renewed_at');

        return new SiteRoutesStatus(
            Row::bool($row, 'is_shown'),
            Row::int($row, 'route_count'),
            Row::nullableTime($row, 'renewed_at'),
        );
    }

    public function lines(): ?array
    {
        return Row::nullableTexts($this->row('lines'), 'lines');
    }

    /** @return array<string, mixed> */
    private function row(string $columns, string $lock = ''): array
    {
        $row = $this->db->fetchAssociative('SELECT ' . $columns . ' FROM site_routes' . $lock);

        return $row === false ? throw new RuntimeException('The table site_routes has lost its row.') : $row;
    }
}
