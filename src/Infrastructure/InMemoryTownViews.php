<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Application\ListTowns\ReadModel\TownVisitView;
use App\Domain\TownVisit;

/** The read model from the in-memory stores, as DbalTownViews from the tables. */
final readonly class InMemoryTownViews implements TownViews
{
    public function __construct(private InMemoryTownVisits $visits, private InMemoryTowns $towns)
    {
    }

    public function all(): array
    {
        $towns = array_values($this->views());
        usort($towns, static fn (TownView $a, TownView $b): int
            => [$b->firstVisitAt, $a->id] <=> [$a->firstVisitAt, $b->id]);

        return $towns;
    }

    public function one(string $townId): ?TownView
    {
        return $this->views()[$townId] ?? null;
    }

    public function ofActivity(string $activityId): array
    {
        $visits = array_values(array_filter(
            $this->visitViews(),
            static fn (TownVisitView $v): bool => $v->activityId === strtolower($activityId),
        ));
        usort($visits, static fn (TownVisitView $a, TownVisitView $b): int => $a->enteredAt <=> $b->enteredAt);

        return $visits;
    }

    public function toTown(string $townId): array
    {
        $visits = array_values(array_filter(
            $this->visitViews(),
            static fn (TownVisitView $v): bool => $v->town->id === $townId,
        ));
        usort($visits, static fn (TownVisitView $a, TownVisitView $b): int => $b->enteredAt <=> $a->enteredAt);

        return $visits;
    }

    public function countries(): array
    {
        $views = [];
        foreach ($this->towns->countries() as $country => $kept) {
            $views[] = new TownCountryView($country, $kept['count'], $kept['at']);
        }

        return $views;
    }

    /** @return list<TownVisitView> */
    private function visitViews(): array
    {
        $towns = $this->views();
        $views = [];
        foreach ($this->visits->all() as $activityId => $visits) {
            foreach ($visits as $visit) {
                $views[] = new TownVisitView($towns[$visit->townId], $activityId, $visit->enteredAt);
            }
        }

        return $views;
    }

    /** @return array<string, TownView> by id */
    private function views(): array
    {
        /** @var array<string, non-empty-list<TownVisit>> $byTown */
        $byTown = [];
        foreach ($this->visits->all() as $visits) {
            foreach ($visits as $visit) {
                $byTown[$visit->townId][] = $visit;
            }
        }

        return array_map(function (array $visits): TownView {
            $town = $this->towns->known($visits[0]->townId);
            $times = array_map(static fn (TownVisit $v) => $v->enteredAt, $visits);

            return new TownView(
                $town->id,
                $town->name,
                $this->towns->countryOf($town->id),
                $town->shape->rings,
                count($visits),
                min($times),
                max($times),
            );
        }, $byTown);
    }
}
