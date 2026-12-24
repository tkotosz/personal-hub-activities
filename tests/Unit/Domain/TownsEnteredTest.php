<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Position;
use App\Domain\Town;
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

    public function testATownIsReachedWithinAKilometerOfItsCenter(): void
    {
        // the center of Riverton is at 47.55, 19.05; a hundredth of a degree to the north is 1.1 km
        self::assertSame(
            [['Riverton', '08:00:00', '08:00:43']],
            self::entered([['08:00:00', 47.5600, 19.05], ['08:01:00', 47.5585, 19.05]], true),
        );
        self::assertSame([['Riverton', '08:00:00', null]], self::entered([['08:00:00', 47.5600, 19.05]], true));
    }

    public function testFromTheNextTownItIsNotReached(): void
    {
        $near = TestTown::of('Riverton', 47.5, 47.6, 19.0, 19.1)->withCenter(Position::fromTrusted(47.599, 19.05));
        $next = TestTown::of('Lakeside', 47.6, 47.7, 19.0, 19.1);
        $track = new Track([
            new TrackPoint(new DateTimeImmutable('2026-12-01T08:00:00Z'), 47.601, 19.05, null, null, null, null),
        ]);

        $visits = new TownsEntered([$near, $next])->enteredBy($track);

        self::assertSame(['Lakeside'], array_map(static fn (TownVisit $v): string => $v->name, $visits));
        self::assertNull($visits[0]->reachedAt);
    }

    public function testWithoutAKnownCenterTheBorderIsEnough(): void
    {
        $outline = TestTown::of('Riverton', 47.5, 47.6, 19.0, 19.1)->outline;
        $town = Town::fromTrusted('relation/1', 'Riverton', $outline, $outline, null);
        $at = new DateTimeImmutable('2026-12-01T08:00:00Z');

        $visits = new TownsEntered([$town])->enteredBy(
            new Track([new TrackPoint($at, 47.501, 19.001, null, null, null, null)]),
        );

        self::assertEquals([new TownVisit('relation/1', 'Riverton', $at, $at)], $visits);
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
     * @return list<list<?string>> with the time it was reached where that is asked for
     */
    private static function entered(array $points, bool $withReached = false): array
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
            static fn (TownVisit $v): array => [
                $v->name,
                $v->enteredAt->format('H:i:s'),
                ...($withReached ? [$v->reachedAt?->format('H:i:s')] : []),
            ],
            $towns->enteredBy($track),
        );
    }
}
