<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListSummits\ReadModel\PeakCountryView;
use App\Application\ListSummits\ReadModel\PeakView;
use App\Application\ListSummits\ReadModel\SummitView;
use App\Application\ListSummits\ReadModel\SummitViews;
use App\Application\ListSummits\ReadModel\SummitVisitView;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\SummitVisit;

/** The read model from the in-memory stores, as DbalSummitViews from the tables. */
final readonly class InMemorySummitViews implements SummitViews
{
    private const float AROUND_DEGREES = 0.5;

    public function __construct(
        private InMemorySummitVisits $visits,
        private InMemoryPeaks $peaks,
        private InMemoryActivities $activities,
    ) {
    }

    public function all(): array
    {
        $summits = array_values($this->summits());
        usort($summits, static fn (SummitView $a, SummitView $b): int
            => [$b->firstVisitAt, $a->id] <=> [$a->firstVisitAt, $b->id]);

        return $summits;
    }

    public function peaksOf(string $country): array
    {
        $reached = $this->summits();
        $peaks = array_filter(
            $this->peaks->ofCountry($country),
            static fn (Peak $p): bool => $p->kind === PeakKind::Peak,
        );
        usort($peaks, static fn (Peak $a, Peak $b): int => $a->id <=> $b->id);

        return array_map(static fn (Peak $p): PeakView => new PeakView($p, isset($reached[$p->id])), $peaks);
    }

    public function ofActivity(string $activityId): array
    {
        $views = array_values(array_filter(
            $this->views(),
            static fn (SummitVisitView $v): bool => $v->activityId === strtolower($activityId),
        ));
        usort($views, static fn (SummitVisitView $a, SummitVisitView $b): int => $a->reachedAt <=> $b->reachedAt);

        return $views;
    }

    public function toSummit(string $summitId): array
    {
        $views = array_values(array_filter(
            $this->views(),
            static fn (SummitVisitView $v): bool => $v->summit->id === $summitId,
        ));
        usort($views, static fn (SummitVisitView $a, SummitVisitView $b): int => $b->reachedAt <=> $a->reachedAt);

        return $views;
    }

    public function countries(): array
    {
        $views = [];
        foreach ($this->peaks->countries() as $country => $kept) {
            $views[] = new PeakCountryView($country, $kept['count'], $kept['at']);
        }

        return $views;
    }

    public function withoutPeaksAround(): array
    {
        $areas = $this->visits->areas();
        $ids = [];
        foreach ($this->activities->all() as $activity) {
            $area = $areas[$activity->id->asString()] ?? null;
            if ($area !== null && $this->peaks->within($area->widenedBy(self::AROUND_DEGREES)) === []) {
                $ids[] = $activity->id->asString();
            }
        }

        return $ids;
    }

    /** @return list<SummitVisitView> */
    private function views(): array
    {
        $summits = $this->summits();
        $views = [];
        foreach ($this->visits->all() as $activityId => $visits) {
            foreach ($visits as $visit) {
                $views[] = new SummitVisitView(
                    $summits[$visit->peak->id],
                    $activityId,
                    $visit->reachedAt,
                    $visit->distanceMeters,
                );
            }
        }

        return $views;
    }

    /** @return array<string, SummitView> by id */
    private function summits(): array
    {
        /** @var array<string, non-empty-list<SummitVisit>> $byPeak */
        $byPeak = [];
        foreach ($this->visits->all() as $visits) {
            foreach ($visits as $visit) {
                $byPeak[$visit->peak->id][] = $visit;
            }
        }

        return array_map(static function (array $visits): SummitView {
            $peak = $visits[0]->peak;
            $times = array_map(static fn (SummitVisit $v) => $v->reachedAt, $visits);

            return new SummitView(
                $peak->id,
                $peak->kind->value,
                $peak->name,
                $peak->elevationMeters,
                $peak->position->latitude,
                $peak->position->longitude,
                count($visits),
                min($times),
                max($times),
            );
        }, $byPeak);
    }
}
