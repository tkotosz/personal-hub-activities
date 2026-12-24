<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

/** A county, province or state with a town the owner was in. */
final readonly class CountyView
{
    public function __construct(
        public string $id,
        public string $name,
        /** The ISO code of its country. */
        public string $country,
        /** @var list<list<float>> its border to draw: rings, each latitude, longitude, latitude, … */
        public array $shape,
    ) {
    }
}
