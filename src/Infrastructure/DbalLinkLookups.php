<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\LinkLookups;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The lookups for links, in PostgreSQL: lookups that found nothing in `link_lookups`, with when to
 * try again (`retry_at`; NULL: never).
 */
final readonly class DbalLinkLookups implements LinkLookups
{
    public function __construct(private Connection $db)
    {
    }

    public function due(string $target, DateTimeImmutable $now, int $limit): array
    {
        $ids = $this->db->fetchFirstColumn(
            'SELECT a.id FROM activities a'
            . ' WHERE NOT EXISTS (SELECT 1 FROM external_ids e WHERE e.activity_id = a.id AND e.target = :target)'
            . ' AND NOT EXISTS (SELECT 1 FROM title_pushes p WHERE p.activity_id = a.id AND p.target = :target)'
            . ' AND NOT EXISTS (SELECT 1 FROM link_lookups l WHERE l.activity_id = a.id AND l.target = :target'
            . ' AND (l.retry_at IS NULL OR l.retry_at > :now))'
            . ' ORDER BY a.started_at DESC LIMIT :limit',
            ['target' => $target, 'now' => $now->format(DATE_ATOM), 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return array_map(static fn (mixed $id): ActivityId => ActivityId::fromStored(is_string($id) ? $id : ''), $ids);
    }

    public function notFound(ActivityId $activity, string $target, DateTimeImmutable $retryAt): void
    {
        $this->db->executeStatement(
            'INSERT INTO link_lookups (activity_id, target, retry_at) VALUES (?::uuid, ?, ?)'
            . ' ON CONFLICT (activity_id, target) DO UPDATE SET retry_at = EXCLUDED.retry_at',
            [$activity->asString(), $target, $retryAt->format(DATE_ATOM)],
        );
    }

    public function notThere(ActivityId $activity, string $target): void
    {
        $this->db->executeStatement(
            'INSERT INTO link_lookups (activity_id, target, retry_at) VALUES (?::uuid, ?, NULL)'
            . ' ON CONFLICT (activity_id, target) DO UPDATE SET retry_at = NULL',
            [$activity->asString(), $target],
        );
    }
}
