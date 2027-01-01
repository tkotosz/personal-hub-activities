<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\Area;
use App\Domain\Summits;
use App\Domain\SummitVisit;
use App\Domain\SummitVisits;
use DateTimeImmutable;

final class InMemorySummitVisits implements SummitVisits
{
    /** @var array<string, array{at: DateTimeImmutable, area: ?Area}> by activity id */
    private array $checks = [];
    /** @var array<string, list<SummitVisit>> by activity id */
    private array $visits = [];

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly InMemoryPeaks $peaks,
    ) {
    }

    public function due(array $sportsLeftOut, int $limit): array
    {
        $due = array_filter($this->activities->all(), function (Activity $a) use ($sportsLeftOut): bool {
            if (
                $a->filePath === null || $a->sport->isVirtual()
                || in_array($a->sport->asString(), $sportsLeftOut, true)
            ) {
                return false;
            }
            $check = $this->checks[$a->id->asString()] ?? null;

            return $check === null || ($check['area'] !== null
                && $this->peaks->changedWithin($check['area']->widenedBy(Summits::MARGIN_DEGREES), $check['at']));
        });
        usort($due, static fn (Activity $a, Activity $b): int => $b->startedAt <=> $a->startedAt);

        return array_map(static fn (Activity $a): ActivityId => $a->id, array_slice($due, 0, $limit));
    }

    public function record(ActivityId $activity, ?Area $area, array $visits, DateTimeImmutable $now): void
    {
        $id = $activity->asString();
        $toGone = array_filter(
            $this->visits[$id] ?? [],
            fn (SummitVisit $v): bool => !$this->peaks->has($v->peak->id),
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
            usort($visits, static fn (SummitVisit $a, SummitVisit $b): int => $a->reachedAt <=> $b->reachedAt);
        }

        return $visits;
    }

    public function reachedBefore(string $peakId, DateTimeImmutable $at): bool
    {
        return array_any(
            array_merge(...array_values($this->visits)),
            static fn (SummitVisit $v): bool => $v->peak->id === $peakId && $v->reachedAt < $at,
        );
    }

    public function countReached(array $sports, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $peaks = [];
        foreach ($this->activities->all() as $activity) {
            $counts = in_array($activity->sport->asString(), $sports, true)
                && $activity->startedAt >= $from && $activity->startedAt <= $to;
            foreach ($counts ? $this->visits[$activity->id->asString()] ?? [] : [] as $visit) {
                $peaks[$visit->peak->id] = true;
            }
        }

        return count($peaks);
    }

    /** @return array<string, list<SummitVisit>> by activity id, of the activities the hub still has */
    public function all(): array
    {
        $ids = array_map(static fn (Activity $a): string => $a->id->asString(), $this->activities->all());

        return array_intersect_key($this->visits, array_flip($ids));
    }

    /** @return array<string, Area> where each checked activity was, by activity id */
    public function areas(): array
    {
        $areas = [];
        foreach ($this->checks as $id => $check) {
            if ($check['area'] !== null) {
                $areas[$id] = $check['area'];
            }
        }

        return $areas;
    }
}
