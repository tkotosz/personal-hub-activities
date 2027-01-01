<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\Area;
use App\Domain\TownVisit;
use App\Domain\TownVisits;
use DateTimeImmutable;

final class InMemoryTownVisits implements TownVisits
{
    /** @var array<string, array{at: DateTimeImmutable, area: ?Area}> by activity id */
    private array $checks = [];
    /** @var array<string, list<TownVisit>> by activity id */
    private array $visits = [];

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly InMemoryTowns $towns,
    ) {
    }

    public function due(array $sportsLeftOut, int $limit): array
    {
        $due = array_filter($this->toCheck($sportsLeftOut), function (Activity $a): bool {
            $check = $this->checks[$a->id->asString()] ?? null;

            return $check === null
                || ($check['area'] !== null && $this->towns->changedWithin($check['area'], $check['at']));
        });
        usort($due, static fn (Activity $a, Activity $b): int => $b->startedAt <=> $a->startedAt);

        return array_map(static fn (Activity $a): ActivityId => $a->id, array_slice($due, 0, $limit));
    }

    public function checkedUntil(DateTimeImmutable $at, array $sportsLeftOut): bool
    {
        return array_all(
            $this->toCheck($sportsLeftOut),
            fn (Activity $a): bool => $a->startedAt > $at || isset($this->checks[$a->id->asString()]),
        );
    }

    public function record(ActivityId $activity, ?Area $area, array $visits, DateTimeImmutable $now): void
    {
        $id = $activity->asString();
        $toGone = array_filter(
            $this->visits[$id] ?? [],
            fn (TownVisit $v): bool => !$this->towns->has($v->townId),
        );
        $this->visits[$id] = [...array_values($toGone), ...$visits];
        $this->checks[$id] = ['at' => $now, 'area' => $area];
    }

    public function forget(ActivityId $activity): void
    {
        unset($this->visits[$activity->asString()], $this->checks[$activity->asString()]);
    }

    public function of(ActivityId $activity): ?array
    {
        $visits = $this->visits[$activity->asString()] ?? null;
        if ($visits !== null) {
            usort($visits, static fn (TownVisit $a, TownVisit $b): int => $a->enteredAt <=> $b->enteredAt);
        }

        return $visits;
    }

    public function reachedBefore(string $townId, DateTimeImmutable $at): bool
    {
        return array_any(
            array_merge(...array_values($this->all())),
            static fn (TownVisit $v): bool => $v->townId === $townId
                && $v->reachedAt !== null && $v->reachedAt < $at,
        );
    }

    public function countReached(array $sports, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $towns = [];
        foreach ($this->activities->all() as $activity) {
            $counts = in_array($activity->sport->asString(), $sports, true)
                && $activity->startedAt >= $from && $activity->startedAt <= $to;
            foreach ($counts ? $this->visits[$activity->id->asString()] ?? [] : [] as $visit) {
                if ($visit->reachedAt !== null) {
                    $towns[$visit->townId] = true;
                }
            }
        }

        return count($towns);
    }

    /** @return array<string, list<TownVisit>> by activity id, of the activities the hub still has */
    public function all(): array
    {
        $ids = array_map(static fn (Activity $a): string => $a->id->asString(), $this->activities->all());

        return array_intersect_key($this->visits, array_flip($ids));
    }

    /**
     * @param list<string> $sportsLeftOut
     * @return array<Activity>
     */
    private function toCheck(array $sportsLeftOut): array
    {
        return array_filter(
            $this->activities->all(),
            static fn (Activity $a): bool => $a->filePath !== null && !$a->sport->isVirtual()
                && !in_array($a->sport->asString(), $sportsLeftOut, true),
        );
    }
}
