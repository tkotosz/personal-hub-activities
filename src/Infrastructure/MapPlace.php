<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Position;

/** A settlement on the map, as one point. */
final readonly class MapPlace
{
    /** The kinds that are read, the largest first. */
    public const array KINDS = ['city', 'town', 'village', 'suburb', 'hamlet'];

    public function __construct(public string $name, public string $kind, public Position $position)
    {
    }

    /** Whether it has this name; a place with names in two languages has both, as `One/Two`. */
    public function isNamed(string $name): bool
    {
        $names = static fn (string $n): array => array_map(trim(...), [$n, ...explode('/', $n)]);

        return array_intersect($names($this->name), $names($name)) !== [];
    }

    /** 0 for the largest kind. */
    public function rank(): int
    {
        $rank = array_search($this->kind, self::KINDS, true);

        return $rank === false ? count(self::KINDS) : $rank;
    }
}
