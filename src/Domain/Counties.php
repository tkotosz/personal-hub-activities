<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The counties the hub knows, country by country. */
interface Counties
{
    /** @param list<County> $counties all the map has for the country now, in place of those kept before */
    public function refresh(string $country, array $counties, DateTimeImmutable $now): void;

    /** When the country was last refreshed; null: never. */
    public function refreshedAt(string $country): ?DateTimeImmutable;

    /** @return list<County> by id */
    public function of(string $country): array;
}
