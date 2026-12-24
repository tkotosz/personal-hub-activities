<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Counties;
use App\Domain\County;
use App\Domain\Outline;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

use function Safe\json_encode;

/** The counties in PostgreSQL (tables `counties` and `county_countries`). */
final readonly class DbalCounties implements Counties
{
    public function __construct(private Connection $db)
    {
    }

    public function refresh(string $country, array $counties, DateTimeImmutable $now): void
    {
        $this->db->executeStatement('DELETE FROM counties WHERE country = ?', [$country]);
        foreach ($counties as $county) {
            $this->db->executeStatement(
                'INSERT INTO counties (id, country, name, shape) VALUES (?, ?, ?, ?)',
                [$county->id, $country, $county->name, json_encode($county->shape->rings)],
            );
        }
        $this->db->executeStatement(
            'INSERT INTO county_countries (country, refreshed_at) VALUES (?, ?)'
            . ' ON CONFLICT (country) DO UPDATE SET refreshed_at = excluded.refreshed_at',
            [$country, $now->format('Y-m-d\TH:i:s.uP')],
        );
    }

    public function refreshedAt(string $country): ?DateTimeImmutable
    {
        $row = $this->db->fetchAssociative('SELECT refreshed_at FROM county_countries WHERE country = ?', [$country]);

        return $row === false ? null : Row::time($row, 'refreshed_at');
    }

    public function of(string $country): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM counties WHERE country = ? ORDER BY id COLLATE "C"',
            [$country],
        );

        return array_map(static fn (array $row): County => County::fromTrusted(
            Row::string($row, 'id'),
            Row::string($row, 'name'),
            Outline::fromTrusted(Rings::read(Row::string($row, 'shape'))),
        ), $rows);
    }
}
