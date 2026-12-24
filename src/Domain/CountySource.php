<?php

declare(strict_types=1);

namespace App\Domain;

/** The map the counties come from (OpenStreetMap). */
interface CountySource
{
    /**
     * @param string $country its ISO code, e.g. HU
     * @return list<County> none for a country without counties
     * @throws TownsUnavailable when the map does not answer with the whole list
     */
    public function countiesOf(string $country): array;
}
