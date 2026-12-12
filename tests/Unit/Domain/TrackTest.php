<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Track;
use App\Domain\TrackPoint;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class TrackTest extends TestCase
{
    public function testThinningKeepsTheFirstAndLastAndSpreadsTheRest(): void
    {
        $track = self::track(101);
        $thinned = $track->thinnedTo(5);
        self::assertSame([0, 25, 50, 75, 100], array_map(self::second(...), $thinned->points));
    }

    public function testAShortTrackStaysAsItIs(): void
    {
        $track = self::track(3);
        self::assertSame($track, $track->thinnedTo(10));
        self::assertSame($track, $track->thinnedTo(3));
    }

    public function testOnePointIsTheFirst(): void
    {
        self::assertSame([0], array_map(self::second(...), self::track(7)->thinnedTo(1)->points));
        self::assertSame([0], array_map(self::second(...), self::track(7)->thinnedTo(0)->points));
    }

    private static function track(int $points): Track
    {
        $start = new DateTimeImmutable('2026-12-01T08:00:00Z');

        return new Track(array_map(
            static fn (int $i): TrackPoint => new TrackPoint(
                $start->modify("+$i seconds"),
                null,
                null,
                null,
                null,
                null,
                null,
            ),
            range(0, $points - 1),
        ));
    }

    private static function second(TrackPoint $point): int
    {
        return $point->time->getTimestamp() - new DateTimeImmutable('2026-12-01T08:00:00Z')->getTimestamp();
    }
}
