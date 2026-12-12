<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * The pushes still owed to the title targets: one per activity and target, replaced when the
 * name changes again before it went out.
 */
interface TitlePushes
{
    /** The activity's name or description changed: every target needs it. */
    public function owe(ActivityId $activity, string $target): void;

    /** @return list<PendingPush> the pushes due at the given time, oldest first */
    public function due(DateTimeImmutable $now, int $limit): array;

    public function done(ActivityId $activity, string $target): void;

    /** Not done: tried again after the given time. */
    public function retryAfter(ActivityId $activity, string $target, DateTimeImmutable $next, string $reason): void;

    /** @return list<PendingPush> every push still owed for the activity */
    public function pendingFor(ActivityId $activity): array;
}
