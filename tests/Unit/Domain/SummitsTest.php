<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Peak;
use App\Domain\Summits;
use App\Domain\SummitVisit;
use App\Domain\Track;
use App\Domain\TrackPoint;
use App\Tests\TestPeak;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** One degree of latitude is 111,195 meters: 0.0009 degrees are 100 meters. */
final class SummitsTest extends TestCase
{
    /** @return iterable<string, array{float, bool}> */
    public static function distances(): iterable
    {
        yield 'on it' => [0.0, true];
        yield '69 meters beside it' => [69.0, true];
        yield '71 meters beside it' => [71.0, false];
    }

    #[DataProvider('distances')]
    public function testReachedWithin70MetersOfTheLine(float $meters, bool $reached): void
    {
        // west to east, the peak between two points 200 meters apart
        $latitude = 47.5 + $meters / 111_195;
        $track = self::track([0, $latitude, 18.9987], [60, $latitude, 19.0013]);

        $visits = new Summits([TestPeak::of('Kettle Hill', 47.5, 19.0)])->reachedBy($track);

        self::assertCount($reached ? 1 : 0, $visits);
        if ($reached) {
            self::assertEqualsWithDelta($meters, $visits[0]->distanceMeters, 0.5);
            self::assertSame('08:00:30', $visits[0]->reachedAt->format('H:i:s'));
        }
    }

    /** @return iterable<string, array{float, ?int, ?float, ?float, bool}> */
    public static function heights(): iterable
    {
        yield 'as high as the summit' => [99.0, 437, 437.0, 437.0, true];
        yield 'too far away, as high as it is' => [101.0, 437, 437.0, 437.0, false];
        yield '10 meters lower' => [99.0, 437, 427.0, 427.0, true];
        yield '11 meters lower' => [99.0, 437, 426.0, 426.0, false];
        yield '10 meters higher' => [99.0, 437, 447.0, 447.0, true];
        yield '11 meters higher' => [99.0, 437, 448.0, 448.0, false];
        yield 'the height where it was closest, halfway' => [99.0, 437, 407.0, 467.0, true];
        yield 'as high only at the end of the line' => [99.0, 437, 377.0, 437.0, false];
        yield 'the map does not say how high' => [99.0, null, 437.0, 437.0, false];
        yield 'the recording does not say how high' => [99.0, 437, null, null, false];
        yield 'no height at the start of the line' => [99.0, 437, null, 437.0, false];
        yield 'no height at the end of the line' => [99.0, 437, 437.0, null, false];
        yield 'close enough, far below it' => [69.0, 437, 300.0, 300.0, true];
    }

    #[DataProvider('heights')]
    public function testReachedWithin100MetersAtTheHeightOfTheSummit(
        float $meters,
        ?int $summit,
        ?float $from,
        ?float $to,
        bool $reached,
    ): void {
        $latitude = 47.5 + $meters / 111_195;
        $track = self::track([0, $latitude, 18.9987, $from], [60, $latitude, 19.0013, $to]);

        $visits = new Summits([TestPeak::of('Kettle Hill', 47.5, 19.0, $summit)])->reachedBy($track);

        self::assertCount($reached ? 1 : 0, $visits);
    }

    public function testAMomentCloserByButTooLowDoesNotHideOneAtTheHeightOfTheSummit(): void
    {
        // 80 meters away on a road below it, then 95 meters away at its height
        $below = 47.5 + 80 / 111_195;
        $level = 47.5 - 95 / 111_195;
        $track = self::track([0, $below, 19.0, 380.0], [3600, 47.52, 19.0, 380.0], [7200, $level, 19.0, 436.0]);

        $visits = new Summits([TestPeak::of('Kettle Hill', 47.5, 19.0, 437)])->reachedBy($track);

        self::assertCount(1, $visits);
        self::assertSame('10:00:00', $visits[0]->reachedAt->format('H:i:s'));
        self::assertEqualsWithDelta(95.0, $visits[0]->distanceMeters, 0.5);
    }

    public function testNoLineIsDrawnOverAPauseInTheRecording(): void
    {
        $peak = TestPeak::of('Kettle Hill', 47.5, 19.0);

        // 400 meters apart: a line within two minutes, a pause when it took longer
        self::assertCount(1, new Summits([$peak])->reachedBy(
            self::track([0, 47.4982, 19.0], [60, 47.5018, 19.0]),
        ));
        self::assertSame([], new Summits([$peak])->reachedBy(
            self::track([0, 47.4982, 19.0], [121, 47.5018, 19.0]),
        ));
        // 190 meters apart: a line, however long it took
        self::assertCount(1, new Summits([$peak])->reachedBy(
            self::track([0, 47.49915, 19.0], [3600, 47.50085, 19.0]),
        ));
        // more than a kilometer apart: never a line
        self::assertSame([], new Summits([$peak])->reachedBy(
            self::track([0, 47.4950, 19.0], [60, 47.5050, 19.0]),
        ));
        // the point after a pause still counts by itself
        self::assertCount(1, new Summits([$peak])->reachedBy(self::track([0, 47.4, 19.0], [3600, 47.5, 19.0])));
    }

    public function testAVisitIsTheClosestMomentAndCountsOnce(): void
    {
        $visits = new Summits([TestPeak::of('Kettle Hill', 47.5, 19.0)])->reachedBy(self::track(
            [0, 47.5004, 19.0],
            [60, 47.5030, 19.0],
            [120, 47.5001, 19.0],
            [180, 47.5030, 19.0],
        ));

        self::assertCount(1, $visits);
        self::assertSame('08:02:00', $visits[0]->reachedAt->format('H:i:s'));
    }

    public function testTwoEntriesOfOneSummitCountOnceTheCloserOne(): void
    {
        $track = self::track([0, 47.5000, 19.0], [60, 47.5009, 19.0]);
        $near = TestPeak::of('Kettle Hill', 47.5000, 19.0001);
        $far = TestPeak::of('KETTLE HILL / Teakogel', 47.5009, 19.0005);
        $other = TestPeak::of('Lantern Rock', 47.5009, 19.0005, id: 'node/9');

        self::assertSame(['Kettle Hill'], self::names(new Summits([$far, $near])->reachedBy($track)));
        self::assertSame(['Kettle Hill', 'Lantern Rock'], self::names(new Summits([$other, $near])->reachedBy($track)));
    }

    public function testTwoSummitsOfTheSameNameFarApartAreTwo(): void
    {
        $track = self::track([0, 47.5000, 19.0], [60, 47.5040, 19.0], [120, 47.5080, 19.0]);
        $peaks = [
            TestPeak::of('Kettle Hill', 47.5000, 19.0, id: 'node/1'),
            TestPeak::of('Kettle Hill', 47.5080, 19.0, id: 'node/2'),
        ];

        self::assertCount(2, new Summits($peaks)->reachedBy($track));
    }

    public function testPointsWithoutAPositionAreSkipped(): void
    {
        $time = new DateTimeImmutable('2026-12-01T08:00:30Z');
        $track = self::track([0, 47.4990, 19.0], [60, 47.5010, 19.0]);
        $track = new Track([
            $track->points[0],
            new TrackPoint($time, null, null, null, 120, null, null),
            $track->points[1],
        ]);

        self::assertCount(1, new Summits([TestPeak::of('Kettle Hill', 47.5, 19.0)])->reachedBy($track));
    }

    public function testFindsPeaksOnBothSidesOfTheEquatorAndGreenwich(): void
    {
        $peaks = [TestPeak::of('Zero Peak', 0.0001, 0.0001), TestPeak::of('Other Peak', -0.0001, -0.0001)];

        self::assertCount(2, new Summits($peaks)->reachedBy(self::track([0, 0.0002, 0.0002], [9, -0.0002, -0.0002])));
    }

    /**
     * @param list<SummitVisit> $visits
     * @return list<string>
     */
    private static function names(array $visits): array
    {
        return array_map(static fn (SummitVisit $v): string => $v->peak->name, $visits);
    }

    /** @param array{0: int, 1: float, 2: float, 3?: ?float} ...$points seconds after 8:00, latitude, longitude, height */
    private static function track(array ...$points): Track
    {
        $start = new DateTimeImmutable('2026-12-01T08:00:00Z');

        return new Track(array_values(array_map(static fn (array $p): TrackPoint => new TrackPoint(
            $start->modify('+' . $p[0] . ' seconds'),
            $p[1],
            $p[2],
            $p[3] ?? null,
            null,
            null,
            null,
        ), $points)));
    }
}
