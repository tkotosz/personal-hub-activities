<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EncodedLine;
use App\Domain\Route;
use App\Domain\Track;
use App\Domain\TrackPoint;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** 0.001 degrees of latitude are 111 meters. */
final class RouteTest extends TestCase
{
    public function testLeavesOutPlacesWithinTenMetersOfTheLine(): void
    {
        self::assertSame(
            [EncodedLine::of([[10.0, 0.0], [10.002, 0.0], [10.003, 0.0004], [10.004, 0.0]])],
            self::routeOf([
                ['08:00:00', 10.0, 0.0],
                ['08:00:30', 10.001, 0.00005],
                ['08:01:00', 10.002, 0.0],
                ['08:01:30', 10.003, 0.0004],
                ['08:02:00', 10.004, 0.0],
            ]),
        );
    }

    public function testIsCutWhereTheRecordingPausedOrJumped(): void
    {
        self::assertSame(
            [
                EncodedLine::of([[10.0, 0.0], [10.001, 0.0]]),
                EncodedLine::of([[10.004, 0.0], [10.005, 0.0]]),
                EncodedLine::of([[10.02, 0.0], [10.021, 0.0]]),
            ],
            self::routeOf([
                ['08:00:00', 10.0, 0.0],
                ['08:00:30', 10.001, 0.0],
                // paused for ten minutes, and moved
                ['08:10:30', 10.004, 0.0],
                ['08:11:00', 10.005, 0.0],
                // a jump of more than a kilometer
                ['08:11:01', 10.02, 0.0],
                ['08:11:30', 10.021, 0.0],
            ]),
        );
    }

    public function testARestInOnePlaceDoesNotCutIt(): void
    {
        self::assertSame(
            [EncodedLine::of([[10.0, 0.0], [10.002, 0.0]])],
            self::routeOf([['08:00:00', 10.0, 0.0], ['08:30:00', 10.001, 0.0], ['08:30:30', 10.002, 0.0]]),
        );
    }

    public function testASinglePlaceBetweenTwoPausesIsNoLine(): void
    {
        self::assertSame(
            [EncodedLine::of([[10.02, 0.0], [10.021, 0.0]])],
            self::routeOf([['08:00:00', 10.0, 0.0], ['08:10:00', 10.02, 0.0], ['08:10:30', 10.021, 0.0]]),
        );
    }

    public function testLeavesOutPointsWithoutAPlaceOnTheMap(): void
    {
        self::assertSame(
            [EncodedLine::of([[10.0, 0.0], [10.001, 0.0]])],
            self::routeOf([['08:00:00', 10.0, 0.0], ['08:00:10', null, null], ['08:00:20', 95.0, 0.0],
                ['08:00:30', 10.001, 0.0]]),
        );
        self::assertSame([], self::routeOf([['08:00:00', null, null]]));
        self::assertSame([], self::routeOf([]));
    }

    /**
     * @param list<array{string, ?float, ?float}> $points time, latitude, longitude
     * @return list<string>
     */
    private static function routeOf(array $points): array
    {
        return Route::of(new Track(array_map(static fn (array $p): TrackPoint => new TrackPoint(
            new DateTimeImmutable('2026-12-01T' . $p[0] . 'Z'),
            $p[1],
            $p[2],
            null,
            null,
            null,
            null,
        ), $points)))->lines;
    }
}
