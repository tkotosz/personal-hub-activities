<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EncodedLine;
use App\Domain\SiteLines;
use PHPUnit\Framework\TestCase;

/** 0.001 degrees are 111 meters, of longitude only near the equator. */
final class SiteLinesTest extends TestCase
{
    public function testLeavesOutPlacesWithinFiftyMetersOfTheLine(): void
    {
        self::assertSame(
            [EncodedLine::of([[0.0, 0.0], [0.003, 0.0007], [0.008, 0.0]], 4)],
            self::lines([[[0.0, 0.0], [0.003, 0.0007], [0.006, 0.0006], [0.007, 0.0002], [0.008, 0.0]]]),
        );
    }

    public function testWritesFourDecimals(): void
    {
        self::assertSame(
            [EncodedLine::of([[1.2345, -5.4321], [1.2445, -5.4321]], 4)],
            self::lines([[[1.23454, -5.43214], [1.24446, -5.43206]]]),
        );
    }

    public function testALineThatStaysInOnePlaceIsNone(): void
    {
        self::assertSame([], self::lines([
            [[1.0, 1.0], [1.00002, 1.00002]],
            // a round of about 40 meters
            [[2.0, 2.0], [2.00035, 2.0], [2.0, 2.0]],
            [[3.0, 3.0]],
            [],
        ]));
    }

    public function testARoundLargerThanThatStays(): void
    {
        self::assertSame(
            [EncodedLine::of([[2.0, 2.0], [2.001, 2.0], [2.0, 2.0]], 4)],
            self::lines([[[2.0, 2.0], [2.001, 2.0], [2.0, 2.0]]]),
        );
    }

    public function testCountsActivitiesNotLinesAndSortsAllLinesTogether(): void
    {
        $north = EncodedLine::of([[50.0, 0.0], [50.01, 0.0]]);
        $south = EncodedLine::of([[-50.0, 0.0], [-50.01, 0.0]]);
        $between = EncodedLine::of([[10.0, 0.0], [10.01, 0.0]]);
        $rest = EncodedLine::of([[10.0, 0.0], [10.0, 0.0]]);

        $one = SiteLines::of([[$north, $south], [$rest], [$between]]);
        $other = SiteLines::of([[$between], [$south, $north]]);

        self::assertSame(2, $one->routeCount);
        self::assertCount(3, $one->lines);
        // the same however the activities come
        self::assertEquals($one, $other);
        $sorted = $one->lines;
        sort($sorted, SORT_STRING);
        self::assertSame($sorted, $one->lines);
    }

    /**
     * @param list<list<array{float, float}>> $lines of one activity
     * @return list<string>
     */
    private static function lines(array $lines): array
    {
        return SiteLines::of([array_map(EncodedLine::of(...), $lines)])->lines;
    }
}
