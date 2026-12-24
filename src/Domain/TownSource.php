<?php

declare(strict_types=1);

namespace App\Domain;

/** The map the towns come from (OpenStreetMap). */
interface TownSource
{
    /**
     * Every town and village of a country (its ISO code, e.g. HU), read one by one while they are
     * asked for: all the borders of a large country at once would not fit into memory.
     *
     * @return iterable<Town>
     * @throws TownsUnavailable also in the middle, when the map does not answer with the whole list
     */
    public function townsOf(string $country): iterable;
}
