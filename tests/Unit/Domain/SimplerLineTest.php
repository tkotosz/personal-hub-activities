<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\SimplerLine;
use PHPUnit\Framework\TestCase;

final class SimplerLineTest extends TestCase
{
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
    }
}
