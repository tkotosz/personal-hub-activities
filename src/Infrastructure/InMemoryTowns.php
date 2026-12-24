<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Area;
use App\Domain\Town;
use App\Domain\Towns;
use DateTimeImmutable;

final class InMemoryTowns implements Towns
{
    /** @var array<string, Town> those the map has, by id */
    private array $towns = [];
    /** @var array<string, string> the country of each of them, by id; also of those gone */
    private array $countryOf = [];
    /** @var array<string, Town> every one the map ever had, by id */
    private array $known = [];
    /** @var array<string, DateTimeImmutable> when each of them was added or changed, by id */
    private array $changedAt = [];
    /** @var array<string, array{at: DateTimeImmutable, count: int}> by country */
    private array $countries = [];

    public function refresh(string $country, iterable $towns, DateTimeImmutable $now): void
    {
        // the whole list first: one that fails in the middle changes nothing
        $towns = [...$towns];
        $before = $this->towns;
        foreach (array_keys($this->countryOf, $country, true) as $id) {
            unset($this->towns[$id]);
        }
        foreach ($towns as $town) {
            $old = $before[$town->id] ?? null;
            $isSame = $old !== null && $old->outline->rings === $town->outline->rings
                && $old->center?->latitude === $town->center?->latitude
                && $old->center?->longitude === $town->center?->longitude;
            $this->towns[$town->id] = $this->known[$town->id] = $town;
            $this->countryOf[$town->id] = $country;
            $this->changedAt[$town->id] = $isSame ? $this->changedAt[$town->id] : $now;
        }
        $this->countries[$country] = ['at' => $now, 'count' => count($towns)];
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
        return array_values(array_filter(
            $this->towns,
            static fn (Town $t): bool => $t->outline->area()->overlaps($area),
        ));
    }

    /** Whether the map still has it. */
    public function has(string $id): bool
    {
        return isset($this->towns[$id]);
    }

    /** Whether a town in the area was added or its border or center changed after the given time. */
    public function changedWithin(Area $area, DateTimeImmutable $since): bool
    {
        return array_any($this->within($area), fn (Town $t): bool => $this->changedAt[$t->id] > $since);
    }

    /** One the map has or had. */
    public function known(string $id): Town
    {
        return $this->known[$id];
    }

    public function countryOf(string $id): string
    {
        return $this->countryOf[$id];
    }

    /** @return array<string, array{at: DateTimeImmutable, count: int}> by country, sorted */
    public function countries(): array
    {
        $countries = $this->countries;
        ksort($countries);

        return $countries;
    }
}
