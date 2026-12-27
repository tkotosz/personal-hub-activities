<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The peaks and passes the hub knows, country by country. */
interface Peaks
{
    /**
     * Keeps what the map has for a country now. A peak it no longer has is not found by `within()`
     * any more, but the visits to it stay. One on a border belongs to both countries, and stays while
     * one of them has it.
     *
     * @param list<Peak> $peaks
     */
    public function refresh(string $country, array $peaks, DateTimeImmutable $now): void;

    /** When the country was last refreshed; null: never. */
    public function refreshedAt(string $country): ?DateTimeImmutable;

    /** How many peaks and passes the last refresh of the country gave. */
    public function countOf(string $country): int;

    /** @return list<Peak> */
    public function within(Area $area): array;
}
