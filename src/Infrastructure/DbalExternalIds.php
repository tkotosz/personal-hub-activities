<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\ExternalIds;
use Doctrine\DBAL\Connection;

/** The activities' ids elsewhere, in PostgreSQL (table `external_ids`). */
final readonly class DbalExternalIds implements ExternalIds
{
    public function __construct(private Connection $db)
    {
    }

    public function of(ActivityId $activity): array
    {
        $ids = [];
        foreach (
            $this->db->fetchAllAssociative(
                'SELECT target, external_id FROM external_ids WHERE activity_id = ?::uuid',
                [$activity->asString()],
            ) as $row
        ) {
            $ids[Row::string($row, 'target')] = Row::string($row, 'external_id');
        }

        return $ids;
    }

    public function onTarget(string $target): array
    {
        $ids = [];
        foreach (
            $this->db->fetchAllAssociative(
                'SELECT activity_id, external_id FROM external_ids WHERE target = ?',
                [$target],
            ) as $row
        ) {
            $ids[Row::string($row, 'activity_id')] = Row::string($row, 'external_id');
        }

        return $ids;
    }

    public function remember(ActivityId $activity, string $target, string $externalId): void
    {
        $this->db->executeStatement(
            'INSERT INTO external_ids (activity_id, target, external_id) VALUES (?::uuid, ?, ?)'
            . ' ON CONFLICT (activity_id, target) DO UPDATE SET external_id = EXCLUDED.external_id',
            [$activity->asString(), $target, $externalId],
        );
    }

    public function forget(ActivityId $activity, string $target): void
    {
        $this->db->executeStatement(
            'DELETE FROM external_ids WHERE activity_id = ?::uuid AND target = ?',
            [$activity->asString(), $target],
        );
    }
}
