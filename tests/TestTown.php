<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Outline;
use App\Domain\Town;

/** Valid towns for tests: rectangles, with an id made from the name (invented names only). */
final class TestTown
{
    private function __construct()
    {
    }

    public static function of(string $name, float $south, float $north, float $west, float $east): Town
    {
        $outline = Outline::fromTrusted([[$south, $west, $north, $west, $north, $east, $south, $east]]);

        return Town::fromTrusted('relation/' . crc32($name), $name, $outline, $outline);
    }
}
