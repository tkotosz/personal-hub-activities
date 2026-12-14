<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\LinkLookups;
use DateTimeImmutable;

final class InMemoryLinkLookups implements LinkLookups
{
    /** @var array<string, array<string, ?DateTimeImmutable>> activity id => target => retry at (null: never) */
    private array $retryAt = [];

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly InMemoryExternalIds $externalIds,
        private readonly InMemoryTitlePushes $pushes,
    ) {
    }

    public function due(string $target, DateTimeImmutable $now, int $limit): array
    {
        $due = array_filter($this->activities->all(), function (Activity $a) use ($target, $now): bool {
            $lookedUp = array_key_exists($target, $this->retryAt[$a->id->asString()] ?? []);
            $retry = $this->retryAt[$a->id->asString()][$target] ?? null;
            foreach ($this->pushes->pendingFor($a->id) as $push) {
                if ($push->target === $target) {
                    return false;
                }
            }

            return !isset($this->externalIds->of($a->id)[$target])
                && (!$lookedUp || ($retry !== null && $retry <= $now));
        });
        usort($due, static fn (Activity $a, Activity $b): int => $b->startedAt <=> $a->startedAt);

        return array_map(static fn (Activity $a): ActivityId => $a->id, array_slice($due, 0, $limit));
    }

    public function notFound(ActivityId $activity, string $target, DateTimeImmutable $retryAt): void
    {
        $this->retryAt[$activity->asString()][$target] = $retryAt;
    }

    public function notThere(ActivityId $activity, string $target): void
    {
        $this->retryAt[$activity->asString()][$target] = null;
    }
}
