<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\InvalidValue;
use App\Domain\Town;
use App\Domain\TownSource;
use App\Domain\TownsUnavailable;
use Generator;

use function Safe\preg_replace;

/**
 * OpenStreetMap's towns with their official borders, a country at a time (OverpassBorders).
 *
 * What counts are the boundary relations of the places with a local government of their own. How
 * those are marked differs by country (MARKED); most have `admin_level=8`.
 */
final readonly class OverpassTowns implements TownSource
{
    private const string MARKED_MOSTLY = '[admin_level=8]';
    /** The countries that mark their towns in another way (checked against their official numbers, 2026-12-24). */
    private const array MARKED = [
        // the code of the municipality; a city that is a district too has a higher level
        'AT' => '[admin_level~"^[468]$"]["ref:at:gkz"~"^[0-9]{5}$"]',
        'DE' => '["de:amtlicher_gemeindeschluessel"~"^[0-9]{8}$"]',
        // the capital is a county too, at level 4
        'HR' => '[admin_level~"^[467]$"][name~"^(Grad|Općina) | općina$"]',
        'PL' => '[admin_level=7]',
    ];
    /** What some countries write before the name: "Town of …", "Municipality of …". */
    private const string TITLE = '/^(Grad|Općina|gmina) (?=\S)/u';

    public function __construct(private OverpassBorders $borders)
    {
    }

    /** @return Generator<int, Town> */
    public function townsOf(string $country): Generator
    {
        $count = 0;
        foreach ($this->borders->of($country, self::MARKED[$country] ?? self::MARKED_MOSTLY) as $found) {
            $outline = $found['border']->outline();
            if ($outline === null) {
                continue;
            }
            $town = Town::from(
                $found['id'],
                preg_replace(self::TITLE, '', $found['name']),
                $outline,
                // a very small one can have nothing left when it is made this simple
                $found['border']->simpler(OverpassBorders::SHAPE_METERS)->outline() ?? $outline,
            );
            if (!$town instanceof InvalidValue) {
                $count++;
                yield $town;
            }
        }
        if ($count === 0) {
            throw new TownsUnavailable(sprintf('OpenStreetMap gave no towns for %s.', $country));
        }
    }
}
