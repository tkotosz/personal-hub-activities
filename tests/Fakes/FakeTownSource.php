<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Town;
use App\Domain\TownSource;
use App\Domain\TownsUnavailable;

/** The map as the tests set it up: the towns of each country. */
final class FakeTownSource implements TownSource
{
    /** @var array<string, array<string, Town>> country => id => town */
    private array $towns = [];
    public bool $busy = false;
    /** Whether the answer breaks off after its last town. */
    public bool $breaksOff = false;
    /** @var list<string> the countries asked for */
    public array $asked = [];

    public function has(string $country, Town $town): void
    {
        $this->towns[$country][$town->id] = $town;
    }

    public function drops(string $country, string $name): void
    {
        $this->towns[$country] = array_filter(
            $this->towns[$country] ?? [],
            static fn (Town $t): bool => $t->name !== $name,
        );
    }

    public function townsOf(string $country): iterable
    {
        $this->asked[] = $country;
        if ($this->busy) {
            throw new TownsUnavailable('The map is busy.', busy: true);
        }
        yield from array_values($this->towns[$country] ?? []);
        if ($this->breaksOff) {
            throw new TownsUnavailable('The list was cut short.');
        }
    }
}
