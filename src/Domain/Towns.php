<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The towns the hub knows, country by country. */
interface Towns
{
    /**
     * Keeps what the map has for a country now. A town it no longer has is not found by `within()`
     * any more, but the visits to it stay. Runs in a transaction of the caller's: when the list
     * fails in the middle, nothing of it is kept.
     *
     * @param iterable<Town> $towns
     */
    public function refresh(string $country, iterable $towns, DateTimeImmutable $now): void;

    /** When the country was last refreshed; null: never. */
    public function refreshedAt(string $country): ?DateTimeImmutable;

    /** How many towns the last refresh of the country gave. */
    public function countOf(string $country): int;

    /** @return list<Town> those whose own area and the given one have a part in common */
    public function within(Area $area): array;
}
