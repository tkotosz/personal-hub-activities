<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Application\ListTowns\ReadModel\TownVisitView;
use App\Domain\TownVisit;
use DateTimeImmutable;

/** The read model from the in-memory stores, as DbalTownViews from the tables. */
final readonly class InMemoryTownViews implements TownViews
{
    public function __construct(private InMemoryTownVisits $visits, private InMemoryTowns $towns)
    {
    }

    public function ofActivity(string $activityId): array
    {
        $reached = [];
        foreach ($this->visits->all()[strtolower($activityId)] ?? [] as $visit) {
            if ($visit->reachedAt !== null) {
                $reached[] = new TownVisitView(
                    $visit->townId,
                    $this->towns->known($visit->townId)->name,
                    $this->towns->countryOf($visit->townId),
                    $visit->reachedAt,
                    !$this->isReachedBefore($visit->townId, $visit->reachedAt),
                );
            }
        }
        usort($reached, static fn (TownVisitView $a, TownVisitView $b): int
            => [$a->at, $a->townId] <=> [$b->at, $b->townId]);

        return $reached;
    }

    public function countries(): array
    {
        $views = [];
        foreach ($this->towns->countries() as $country => $kept) {
            $views[] = new TownCountryView($country, $kept['count'], $kept['at']);
        }

        return $views;
    }

    private function isReachedBefore(string $townId, DateTimeImmutable $at): bool
    {
        return array_any($this->visits->all(), static fn (array $visits): bool => array_any(
            $visits,
            static fn (TownVisit $v): bool => $v->townId === $townId && $v->reachedAt !== null && $v->reachedAt < $at,
        ));
    }
}
