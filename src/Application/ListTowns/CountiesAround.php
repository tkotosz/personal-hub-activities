<?php

declare(strict_types=1);

namespace App\Application\ListTowns;

use App\Application\ListTowns\ReadModel\CountyView;
use App\Application\ListTowns\ReadModel\TownView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Domain\Counties;
use App\Domain\County;
use App\Domain\Position;

/** The counties with at least one town the owner was in: all the others would crowd the map. */
final readonly class CountiesAround
{
    public function __construct(private TownViews $towns, private Counties $counties)
    {
    }

    /** @return list<CountyView> */
    public function run(): array
    {
        /** @var array<string, list<Position>> $middles by country */
        $middles = [];
        foreach ($this->towns->all() as $town) {
            $middles[$town->country][] = self::middle($town);
        }
        ksort($middles);
        $around = [];
        foreach ($middles as $country => $positions) {
            foreach ($this->counties->of($country) as $county) {
                if (self::holdsOne($county, $positions)) {
                    $around[] = new CountyView($county->id, $county->name, $country, $county->shape->rings);
                }
            }
        }

        return $around;
    }

    /** @param list<Position> $positions */
    private static function holdsOne(County $county, array $positions): bool
    {
        $area = $county->shape->area();

        return array_any(
            $positions,
            static fn (Position $p): bool => $area->holds($p) && $county->shape->holds($p),
        );
    }

    /** The average of its first ring's corners: in the town, or near enough to be in its county. */
    private static function middle(TownView $town): Position
    {
        $latitudes = $longitudes = [];
        foreach ($town->shape[0] as $i => $degrees) {
            if ($i % 2 === 0) {
                $latitudes[] = $degrees;
            } else {
                $longitudes[] = $degrees;
            }
        }

        return Position::fromTrusted(
            array_sum($latitudes) / count($latitudes),
            array_sum($longitudes) / count($longitudes),
        );
    }
}
