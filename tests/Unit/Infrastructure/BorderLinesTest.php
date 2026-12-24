<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\BorderLines;
use App\Infrastructure\SimplerLine;
use PHPUnit\Framework\TestCase;

final class BorderLinesTest extends TestCase
{
    public function testJoinsTheLinesInAnyOrderAndDirection(): void
    {
        $outline = new BorderLines([
            [[0.0, 0.0], [0.0, 1.0]],
            [[1.0, 0.0], [1.0, 1.0]],
            [[1.0, 1.0], [0.0, 1.0]],
            [[0.0, 0.0], [1.0, 0.0]],
            [[0.2, 0.2], [0.2, 0.4], [0.4, 0.4], [0.2, 0.2]],
        ])->outline();

        self::assertSame(
            [[0.0, 0.0, 0.0, 1.0, 1.0, 1.0, 1.0, 0.0], [0.2, 0.2, 0.2, 0.4, 0.4, 0.4]],
            $outline?->rings,
        );
    }

    public function testABorderWithAGapIsNone(): void
    {
        self::assertNull(new BorderLines([[[0.0, 0.0], [0.0, 1.0]], [[0.0, 1.0], [1.0, 1.0]]])->outline());
        self::assertNull(new BorderLines([])->outline());
        self::assertNull(new BorderLines([[]])->outline());
    }

    public function testLeavesOutCornersCloseToTheLineAndKeepsTheEnds(): void
    {
        // 0.0001 degrees are 11 meters
        $line = [[0.0, 0.0], [0.00005, 0.001], [0.0, 0.002], [0.001, 0.003], [0.0, 0.004]];

        self::assertSame([[0.0, 0.0], [0.0, 0.002], [0.001, 0.003], [0.0, 0.004]], SimplerLine::of($line, 10.0));
        self::assertSame([[0.0, 0.0], [0.0, 0.004]], SimplerLine::of($line, 200.0));
        self::assertSame($line, SimplerLine::of($line, 1.0));
    }

    public function testKeepsARingOpenEnoughToHoldSomething(): void
    {
        $ring = [[0.0, 0.0], [0.0, 0.01], [0.01, 0.01], [0.01, 0.0], [0.0, 0.0]];

        self::assertSame($ring, SimplerLine::of($ring, 100.0));
        self::assertNull(new BorderLines([$ring])->simpler(5000.0)->outline());
    }
}
