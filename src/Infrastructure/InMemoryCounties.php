<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Counties;
use App\Domain\County;
use DateTimeImmutable;

final class InMemoryCounties implements Counties
{
    /** @var array<string, array{at: DateTimeImmutable, counties: list<County>}> by country */
    private array $countries = [];

    public function refresh(string $country, array $counties, DateTimeImmutable $now): void
    {
        usort($counties, static fn (County $a, County $b): int => $a->id <=> $b->id);
        $this->countries[$country] = ['at' => $now, 'counties' => $counties];
    }

    public function refreshedAt(string $country): ?DateTimeImmutable
    {
        return $this->countries[$country]['at'] ?? null;
    }

    public function of(string $country): array
    {
        return $this->countries[$country]['counties'] ?? [];
    }
}
