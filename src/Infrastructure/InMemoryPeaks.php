<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Area;
use App\Domain\Peak;
use App\Domain\Peaks;
use DateTimeImmutable;

final class InMemoryPeaks implements Peaks
{
    /** @var array<string, Peak> those the map has, by id */
    private array $peaks = [];
    /** @var array<string, array<string, true>> the ids of each country's; one on a border is in both, by country */
    private array $ofCountry = [];
    /** @var array<string, DateTimeImmutable> when each of them was added or moved, by id */
    private array $changedAt = [];
    /** @var array<string, array{at: DateTimeImmutable, count: int}> by country */
    private array $countries = [];

    public function refresh(string $country, array $peaks, DateTimeImmutable $now): void
    {
        $before = $this->peaks;
        $changedBefore = $this->changedAt;
        $this->ofCountry[$country] = [];
        foreach ($peaks as $peak) {
            $this->ofCountry[$country][$peak->id] = true;
        }
        $known = array_replace(...array_values($this->ofCountry));
        $this->peaks = array_intersect_key($this->peaks, $known);
        $this->changedAt = array_intersect_key($this->changedAt, $known);
        foreach ($peaks as $peak) {
            $old = $before[$peak->id] ?? null;
            $unmoved = $old !== null && $old->position->metersTo($peak->position) === 0.0;
            $this->peaks[$peak->id] = $peak;
            $this->changedAt[$peak->id] = $unmoved ? $changedBefore[$peak->id] : $now;
        }
        $this->countries[$country] = ['at' => $now, 'count' => count($peaks)];
    }

    public function refreshedAt(string $country): ?DateTimeImmutable
    {
        return $this->countries[$country]['at'] ?? null;
    }

    public function countOf(string $country): int
    {
        return $this->countries[$country]['count'] ?? 0;
    }

    public function within(Area $area): array
    {
        return array_values(array_filter($this->peaks, static fn (Peak $p): bool => $area->holds($p->position)));
    }

    /** @return list<Peak> */
    public function ofCountry(string $country): array
    {
        return array_values(array_intersect_key($this->peaks, $this->ofCountry[$country] ?? []));
    }

    /** Whether the map still has it. */
    public function has(string $id): bool
    {
        return isset($this->peaks[$id]);
    }

    /** Whether a peak in the area was added or moved after the given time. */
    public function changedWithin(Area $area, DateTimeImmutable $since): bool
    {
        foreach ($this->within($area) as $peak) {
            if ($this->changedAt[$peak->id] > $since) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, array{at: DateTimeImmutable, count: int}> by country, sorted */
    public function countries(): array
    {
        $countries = $this->countries;
        ksort($countries);

        return $countries;
    }
}
