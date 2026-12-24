<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Area;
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
 *
 * Their centers: the point the map names in the border's relation. Where it names none, the settlement
 * inside the border with the town's name, else the largest one.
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
        /** @var list<array{town: Town, area: Area, place: ?MapPlace}> $withoutCenter with the best place so far */
        $withoutCenter = [];
        foreach ($this->borders->withPlaces($country, self::MARKED[$country] ?? self::MARKED_MOSTLY) as $found) {
            if ($found instanceof MapPlace) {
                // they come after the last border
                foreach ($withoutCenter as $i => ['town' => $town, 'area' => $area, 'place' => $best]) {
                    if (
                        $area->holds($found->position)
                        && self::isBetter($found, $best, $town->name)
                        && $town->outline->holds($found->position)
                    ) {
                        $withoutCenter[$i]['place'] = $found;
                    }
                }
                continue;
            }
            $town = self::town($found);
            if ($town === null) {
                continue;
            }
            $count++;
            if ($town->center === null) {
                $withoutCenter[] = ['town' => $town, 'area' => $town->outline->area(), 'place' => null];
            } else {
                yield $town;
            }
        }
        foreach ($withoutCenter as ['town' => $town, 'place' => $place]) {
            yield $place === null ? $town : $town->withCenter($place->position);
        }
        if ($count === 0) {
            throw new TownsUnavailable(sprintf('OpenStreetMap gave no towns for %s.', $country));
        }
    }

    private static function town(MapBorder $found): ?Town
    {
        $outline = $found->lines->outline();
        if ($outline === null) {
            return null;
        }
        $town = Town::from(
            $found->id,
            preg_replace(self::TITLE, '', $found->name),
            $outline,
            // a very small one can have nothing left when it is made this simple
            $found->lines->simpler(OverpassBorders::SHAPE_METERS)->outline() ?? $outline,
            // one outside is a mistake on the map, or an office in the next town
            $found->center !== null && $outline->holds($found->center) ? $found->center : null,
        );

        return $town instanceof Town ? $town : null;
    }

    /** The place with the town's own name comes first, then the larger kind. */
    private static function isBetter(MapPlace $place, ?MapPlace $best, string $town): bool
    {
        return $best === null
            || [$place->isNamed($town) ? 0 : 1, $place->rank()] < [$best->isNamed($town) ? 0 : 1, $best->rank()];
    }
}
