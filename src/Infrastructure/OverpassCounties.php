<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\County;
use App\Domain\CountySource;

/**
 * OpenStreetMap's counties with their borders, a country at a time (OverpassBorders): the parts of a
 * country that have a code in ISO 3166-2 (`XX-12`), at the level it has its counties, provinces or
 * states. Some countries have none, and give such codes to their towns.
 */
final readonly class OverpassCounties implements CountySource
{
    private const int LEVEL_MOSTLY = 6;
    private const array LEVEL = ['AT' => 4, 'DE' => 4, 'HR' => 4, 'PL' => 4, 'SK' => 4];

    public function __construct(private OverpassBorders $borders)
    {
    }

    public function countiesOf(string $country): array
    {
        $level = self::LEVEL[$country] ?? self::LEVEL_MOSTLY;
        $marked = sprintf('[admin_level=%d]["ISO3166-2"~"^%s-"]', $level, $country);
        $counties = [];
        foreach ($this->borders->of($country, $marked) as ['id' => $id, 'name' => $name, 'border' => $border]) {
            $shape = $border->simpler(OverpassBorders::SHAPE_METERS)->outline();
            $county = $shape === null ? null : County::from($id, $name, $shape);
            if ($county instanceof County) {
                // by id: the map may name one twice
                $counties[$id] = $county;
            }
        }

        return array_values($counties);
    }
}
