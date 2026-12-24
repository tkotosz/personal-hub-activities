<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Peak;
use App\Domain\PeakSource;
use App\Domain\PeaksUnavailable;

/** The map as the tests set it up: the peaks of each country. */
final class FakePeakSource implements PeakSource
{
    /** @var array<string, array<string, Peak>> country => id => peak */
    private array $peaks = [];
    public bool $busy = false;
    /** @var list<string> the countries asked for */
    public array $asked = [];

    public function has(string $country, Peak $peak): void
    {
        $this->peaks[$country][$peak->id] = $peak;
    }

    public function drops(string $country, string $name): void
    {
        $this->peaks[$country] = array_filter(
            $this->peaks[$country] ?? [],
            static fn (Peak $p): bool => $p->name !== $name,
        );
    }

    public function peaksOf(string $country): array
    {
        $this->asked[] = $country;
        if ($this->busy) {
            throw new PeaksUnavailable('The map is busy.', busy: true);
        }

        return array_values($this->peaks[$country] ?? []);
    }
}
