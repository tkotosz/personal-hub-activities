<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\County;
use App\Domain\CountySource;
use App\Domain\TownsUnavailable;

/** The map as the tests set it up: the counties of each country. */
final class FakeCountySource implements CountySource
{
    /** @var array<string, list<County>> by country */
    public array $counties = [];
    public bool $busy = false;
    /** @var list<string> the countries asked for */
    public array $asked = [];

    public function countiesOf(string $country): array
    {
        $this->asked[] = $country;
        if ($this->busy) {
            throw new TownsUnavailable('The map is busy.', busy: true);
        }

        return $this->counties[$country] ?? [];
    }
}
