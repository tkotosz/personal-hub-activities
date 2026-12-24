<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\TownsEntered;
use App\Domain\TownVisit;
use App\Domain\Track;
use App\Domain\TrackPoint;
use App\Tests\TestTown;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class TownsEnteredTest extends TestCase
{
    public function testGivesEachTownOnceWithTheTimeItWasFirstEntered(): void
    {
        $visits = self::entered([
            ['08:00:00', 47.5950, 19.05],
            ['08:01:00', 47.5990, 19.05],
            ['08:02:00', 47.6010, 19.05],
            ['08:03:00', 47.5990, 19.05],
        ]);

        self::assertSame([['Riverton', '08:00:00'], ['Lakeside', '08:01:33']], $visits);
    }

    public function testFindsATownTheLineOnlyCutsThrough(): void
    {
        // over a corner of Riverton, with a point on each side of it
        self::assertSame(
            [['Riverton', '08:00:28']],
            self::entered([['08:00:00', 47.4990, 19.001], ['08:01:00', 47.5015, 18.9990]]),
        );
    }

    public function testKnowsNothingOfAPause(): void
    {
        self::assertSame([], self::entered([['08:00:00', 47.4990, 19.05], ['08:30:00', 47.7010, 19.05]]));
    }

    public function testLeavesOutPointsWithoutAPosition(): void
    {
        self::assertSame(
            [['Riverton', '08:00:01']],
            self::entered([['08:00:00', null, null], ['08:00:01', 47.55, 19.05], ['08:00:02', null, null]]),
        );
    }

    /**
     * @param list<array{string, ?float, ?float}> $points
     * @return list<array{string, string}>
     */
    private static function entered(array $points): array
    {
        $towns = new TownsEntered([
            TestTown::of('Riverton', 47.5, 47.6, 19.0, 19.1),
            TestTown::of('Lakeside', 47.6, 47.7, 19.0, 19.1),
        ]);
        $track = new Track(array_map(static fn (array $p): TrackPoint => new TrackPoint(
            new DateTimeImmutable('2026-12-01T' . $p[0] . 'Z'),
            $p[1],
            $p[2],
            null,
            null,
            null,
            null,
        ), $points));

        return array_map(
            static fn (TownVisit $v): array => [$v->name, $v->enteredAt->format('H:i:s')],
            $towns->enteredBy($track),
        );
    }
}
