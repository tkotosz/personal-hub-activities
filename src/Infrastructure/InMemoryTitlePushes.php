<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\PendingPush;
use App\Domain\TitlePushes;
use DateTimeImmutable;

final class InMemoryTitlePushes implements TitlePushes
{
    /** @var array<string, PendingPush> by "<activity> <target>", in the order owed */
    private array $pending = [];

    public function owe(ActivityId $activity, string $target): void
    {
        $key = $activity->asString() . ' ' . $target;
        unset($this->pending[$key]);
        $this->pending[$key] = new PendingPush($activity, $target, 0, null, null);
    }

    public function due(DateTimeImmutable $now, int $limit): array
    {
        $due = array_filter(
            $this->pending,
            static fn (PendingPush $p): bool => $p->nextAttemptAt === null || $p->nextAttemptAt <= $now,
        );

        return array_slice(array_values($due), 0, $limit);
    }

    public function done(ActivityId $activity, string $target): void
    {
        unset($this->pending[$activity->asString() . ' ' . $target]);
    }

    public function retryAfter(ActivityId $activity, string $target, DateTimeImmutable $next, string $reason): void
    {
        $key = $activity->asString() . ' ' . $target;
        $current = $this->pending[$key] ?? null;
        if ($current !== null) {
            $this->pending[$key] = new PendingPush($activity, $target, $current->attempts + 1, $next, $reason);
        }
    }

    public function pendingFor(ActivityId $activity): array
    {
        return array_values(array_filter(
            $this->pending,
            static fn (PendingPush $p): bool => $p->activity->equals($activity),
        ));
    }
}
