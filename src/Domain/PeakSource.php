<?php

declare(strict_types=1);

namespace App\Domain;

/** The map the peaks come from (OpenStreetMap). */
interface PeakSource
{
    /**
     * Every named peak and pass of a country (its ISO code, e.g. HU).
     *
     * @return list<Peak>
     * @throws PeaksUnavailable when the map does not answer, or not with the whole list
     */
    public function peaksOf(string $country): array;
}
