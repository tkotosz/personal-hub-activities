<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use DateTimeImmutable;

final class InMemoryActivityWeathers implements ActivityWeathers
{
    /** @var array<string, array{weather: ?ActivityWeather, retryAt: ?DateTimeImmutable}> by activity id */
    private array $lookedUp = [];

    public function __construct(private readonly InMemoryActivities $activities)
    {
    }

    public function due(DateTimeImmutable $now, int $limit): array
    {
        $due = array_filter($this->activities->all(), function (Activity $a) use ($now): bool {
            if ($a->filePath === null || $a->sport->isVirtual()) {
                return false;
            }
            $lookedUp = $this->lookedUp[$a->id->asString()] ?? null;

            return $lookedUp === null || ($lookedUp['retryAt'] !== null && $lookedUp['retryAt'] <= $now);
        });
        usort($due, static fn (Activity $a, Activity $b): int => $b->startedAt <=> $a->startedAt);

        return array_map(static fn (Activity $a): ActivityId => $a->id, array_slice($due, 0, $limit));
    }

    public function record(ActivityId $activity, ?ActivityWeather $weather): void
    {
        $this->lookedUp[$activity->asString()] = ['weather' => $weather, 'retryAt' => null];
    }

    public function retryAfter(ActivityId $activity, DateTimeImmutable $next): void
    {
        $this->lookedUp[$activity->asString()] = ['weather' => $this->of($activity), 'retryAt' => $next];
    }

    public function forget(ActivityId $activity): void
    {
        unset($this->lookedUp[$activity->asString()]);
    }

    public function of(ActivityId $activity): ?ActivityWeather
    {
        return $this->lookedUp[$activity->asString()]['weather'] ?? null;
    }
}
