<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\SentLines;
use Doctrine\DBAL\Connection;

/** The lines last sent, in PostgreSQL (table `sent_lines`). */
final readonly class DbalSentLines implements SentLines
{
    public function __construct(private Connection $db)
    {
    }

    public function of(ActivityId $activity): string
    {
        $lines = $this->db->fetchOne(
            'SELECT lines FROM sent_lines WHERE activity_id = ?::uuid',
            [$activity->asString()],
        );

        return is_string($lines) ? $lines : '';
    }

    public function remember(ActivityId $activity, string $lines): void
    {
        $this->db->executeStatement(
            'INSERT INTO sent_lines (activity_id, lines, sent_at) VALUES (?::uuid, ?, now())'
            . ' ON CONFLICT (activity_id) DO UPDATE SET lines = excluded.lines, sent_at = excluded.sent_at',
            [$activity->asString(), $lines],
        );
    }
}
