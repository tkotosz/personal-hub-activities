<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\SiteActivities;
use DateTimeImmutable;

final class InMemorySiteActivities implements SiteActivities
{
    /** @var array<string, true> by activity id */
    private array $off = [];

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly InMemoryActivityEnds $ends,
    ) {
    }

    public function isKeptOff(ActivityId $activity): bool
    {
        return isset($this->off[$activity->asString()]);
    }

    public function keepOff(ActivityId $activity, bool $isOff): bool
    {
        if ($this->activities->get($activity) === null || $this->isKeptOff($activity) === $isOff) {
            return false;
        }
        if ($isOff) {
            $this->off[$activity->asString()] = true;
        } else {
            unset($this->off[$activity->asString()]);
        }

        return true;
    }

    public function routes(DateTimeImmutable $endedUntil, array $sportsLeftOut): iterable
    {
        $routes = [];
        foreach ($this->activities->all() as $activity) {
            $lines = $this->ends->routeOf($activity->id)->lines ?? [];
            $endedAt = $this->ends->endedAt($activity->id);
            if (
                $lines !== [] && !$this->isKeptOff($activity->id)
                && !in_array($activity->sport->asString(), $sportsLeftOut, true)
                && $endedAt !== null && $endedAt <= $endedUntil
            ) {
                $routes[] = $lines;
            }
        }

        return $routes;
    }
}
