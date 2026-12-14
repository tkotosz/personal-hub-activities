<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Which activities still need their copy on a title target looked up, for a link: those with no
 * id there, no name owed to it (the push finds the copy anyway), and no lookup that found nothing
 * and is not to be tried again yet, or ever.
 */
interface LinkLookups
{
    /** @return list<ActivityId> at most $limit activities to look up at the target, newest first */
    public function due(string $target, DateTimeImmutable $now, int $limit): array;

    /** The lookup found no copy: not tried again before $retryAt. */
    public function notFound(ActivityId $activity, string $target, DateTimeImmutable $retryAt): void;

    /** The lookup found no copy, and none will turn up any more: never looked up there again. */
    public function notThere(ActivityId $activity, string $target): void;
}
