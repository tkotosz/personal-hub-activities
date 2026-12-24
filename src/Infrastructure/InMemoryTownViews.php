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
        return $this->towns(true);
    }

    public function passed(): array
    {
        return $this->towns(false);
    }

    public function one(string $townId): ?TownView
    {
        return $this->views()[$townId] ?? null;
    }

    public function ofActivity(string $activityId): array
    {
        $towns = $this->views();
        $reached = [];
        foreach ($this->visits->all()[strtolower($activityId)] ?? [] as $visit) {
            if ($visit->reachedAt !== null) {
                $reached[] = new TownVisitView($towns[$visit->townId], strtolower($activityId), $visit->reachedAt);
            }
        }
        usort($reached, static fn (TownVisitView $a, TownVisitView $b): int => $a->at <=> $b->at);

        return $reached;
    }

    public function toTown(string $townId): array
    {
        $town = $this->one($townId);
        if ($town === null) {
            return [];
        }
        $views = [];
        foreach ($this->visits->all() as $activityId => $visits) {
            foreach ($visits as $visit) {
                $at = $town->isCollected ? $visit->reachedAt : $visit->enteredAt;
                if ($visit->townId === $townId && $at !== null) {
                    $views[] = new TownVisitView($town, $activityId, $at);
                }
            }
        }
        usort($views, static fn (TownVisitView $a, TownVisitView $b): int => $b->at <=> $a->at);

        return $views;
    }

    public function countries(): array
    {
        $views = [];
        foreach ($this->towns->countries() as $country => $kept) {
            $views[] = new TownCountryView($country, $kept['count'], $kept['at']);
        }

        return $views;
    }

    /** @return list<TownView> */
    private function towns(bool $isCollected): array
    {
        $towns = array_values(array_filter(
            $this->views(),
            static fn (TownView $t): bool => $t->isCollected === $isCollected,
        ));
        usort($towns, static fn (TownView $a, TownView $b): int
            => [$b->firstVisitAt, $a->id] <=> [$a->firstVisitAt, $b->id]);

        return $towns;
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
            $reached = array_filter(array_map(static fn (TownVisit $v) => $v->reachedAt, $visits));
            $times = $reached === [] ? array_map(static fn (TownVisit $v) => $v->enteredAt, $visits) : $reached;

            return new TownView(
                $town->id,
                $town->name,
                $this->towns->countryOf($town->id),
                $reached !== [],
                $town->shape->rings,
                count($times),
                min($times),
                max($times),
            );
        }, $byTown);
    }
}
