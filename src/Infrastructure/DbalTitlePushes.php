<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\PendingPush;
use App\Domain\TitlePushes;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

/** Pushes owed, in PostgreSQL (table `title_pushes`). */
final readonly class DbalTitlePushes implements TitlePushes
{
    public function __construct(private Connection $db)
    {
    }

    public function owe(ActivityId $activity, string $target): void
    {
        $this->db->executeStatement(
            'INSERT INTO title_pushes (activity_id, target, attempts, next_attempt_at, last_error, owed_at)'
            . ' VALUES (?, ?, 0, NULL, NULL, clock_timestamp())'
            . ' ON CONFLICT (activity_id, target) DO UPDATE'
            . ' SET attempts = 0, next_attempt_at = NULL, last_error = NULL, owed_at = clock_timestamp()',
            [$activity->asString(), $target],
        );
    }

    public function due(DateTimeImmutable $now, int $limit): array
    {
        return $this->pushes(
            'next_attempt_at IS NULL OR next_attempt_at <= ?::timestamptz ORDER BY owed_at LIMIT ' . max(1, $limit),
            [self::time($now)],
        );
    }

    public function done(ActivityId $activity, string $target): void
    {
        $this->db->executeStatement(
            'DELETE FROM title_pushes WHERE activity_id = ? AND target = ?',
            [$activity->asString(), $target],
        );
    }

    public function retryAfter(ActivityId $activity, string $target, DateTimeImmutable $next, string $reason): void
    {
        $this->db->executeStatement(
            'UPDATE title_pushes SET attempts = attempts + 1, next_attempt_at = ?::timestamptz, last_error = ?'
            . ' WHERE activity_id = ? AND target = ?',
            [self::time($next), $reason, $activity->asString(), $target],
        );
    }

    public function pendingFor(ActivityId $activity): array
    {
        return $this->pushes('activity_id = ? ORDER BY target', [$activity->asString()]);
    }

    /**
     * @param list<string> $params
     * @return list<PendingPush>
     */
    private function pushes(string $where, array $params): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT activity_id, target, attempts, next_attempt_at, last_error FROM title_pushes WHERE ' . $where,
            $params,
        );

        return array_map(static fn (array $row): PendingPush => new PendingPush(
            ActivityId::fromStored(Row::string($row, 'activity_id')),
            Row::string($row, 'target'),
            Row::int($row, 'attempts'),
            Row::nullableTime($row, 'next_attempt_at'),
            Row::nullableString($row, 'last_error'),
        ), $rows);
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP');
    }
}
