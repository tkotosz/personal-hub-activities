<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListSummits\ReadModel\PeakCountryView;
use App\Application\ListSummits\ReadModel\PeakView;
use App\Application\ListSummits\ReadModel\SummitView;
use App\Application\ListSummits\ReadModel\SummitViews;
use App\Application\ListSummits\ReadModel\SummitVisitView;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\Area;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Peaks;
use App\Domain\SummitVisit;
use App\Domain\SummitVisits;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalPeaks;
use App\Infrastructure\DbalSummitViews;
use App\Infrastructure\DbalSummitVisits;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryPeaks;
use App\Infrastructure\InMemorySummitViews;
use App\Infrastructure\InMemorySummitVisits;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use App\Tests\TestPeak;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The peaks, the visits and what is read of them: the same from PostgreSQL and from memory. */
final class SummitsTest extends TestCase
{
    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testTellsWhetherAPeakWasReachedBefore(Closure $make): void
    {
        [$activities, $peaks, $visits] = $make();
        $activities->add($first = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'First'));
        $activities->add($second = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Second'));
        $hill = TestPeak::of('Kettle Hill', 47.5, 19.0);
        $rock = TestPeak::of('Lantern Rock', 47.6, 19.0);
        $peaks->refresh('HU', [$hill, $rock], self::day(1));
        $area = new Area(47.4, 47.7, 18.9, 19.1);
        $visits->record($second->id, $area, [
            self::visit($hill, '2026-12-02T09:00:00Z', 5.0),
            self::visit($rock, '2026-12-02T10:00:00Z', 5.0),
        ], self::day(1));
        $visits->record($first->id, $area, [self::visit($hill, '2026-12-01T09:00:00Z', 5.0)], self::day(1));

        self::assertTrue($visits->reachedBefore($hill->id, new DateTimeImmutable('2026-12-02T09:00:00Z')));
        self::assertFalse($visits->reachedBefore($hill->id, new DateTimeImmutable('2026-12-01T09:00:00Z')));
        self::assertFalse($visits->reachedBefore($rock->id, new DateTimeImmutable('2026-12-02T10:00:00Z')));
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testCountsTheDifferentPeaksReachedBySportsInATime(Closure $make): void
    {
        [$activities, $peaks, $visits] = $make();
        $hill = TestPeak::of('Kettle Hill', 47.5, 19.0);
        $rock = TestPeak::of('Lantern Rock', 47.6, 19.0);
        $knob = TestPeak::of('Birch Knob', 47.65, 19.0);
        $peaks->refresh('HU', [$hill, $rock, $knob], self::day(1));
        $rides = [
            ['1', '2026-12-01T08:00:00Z', 'cycling', [$knob]],
            ['2', '2026-12-02T08:00:00Z', 'cycling', [$hill, $rock]],
            ['3', '2026-12-03T08:00:00Z', 'hiking', [$knob]],
            ['4', '2026-12-04T08:00:00Z', 'virtual_ride', [$hill]],
            ['5', '2026-12-05T08:00:00Z', 'cycling', [$knob]],
        ];
        foreach ($rides as [$id, $start, $sport, $reached]) {
            $activities->add($activity = TestActivity::fromGarmin($id, $start, 'Riverton', sport: $sport));
            $visits->record($activity->id, new Area(47.4, 47.7, 18.9, 19.1), array_map(
                static fn (Peak $peak): SummitVisit => self::visit($peak, $start, 5.0),
                $reached,
            ), self::day(1));
        }
        $count = static fn (string $from, string $to, string ...$sports): int => $visits->countReached(
            ['walking', ...array_values($sports)],
            new DateTimeImmutable($from),
            new DateTimeImmutable($to),
        );

        self::assertSame(2, $count('2026-12-02T08:00:00Z', '2026-12-04T08:00:00Z', 'cycling', 'virtual_ride'));
        self::assertSame(3, $count('2026-12-01T00:00:00Z', '2026-12-04T09:00:00+01:00', 'cycling', 'virtual_ride'));
        self::assertSame(1, $count('2026-12-01T00:00:00Z', '2026-12-31T00:00:00Z', 'hiking'));
        self::assertSame(0, $count('2026-12-01T00:00:00Z', '2026-12-31T00:00:00Z'));
    }

    /** @return iterable<string, array{Closure(): array{Activities, Peaks, SummitVisits, SummitViews}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $activities = new InMemoryActivities();
            $peaks = new InMemoryPeaks();
            $visits = new InMemorySummitVisits($activities, $peaks);

            return [$activities, $peaks, $visits, new InMemorySummitViews($visits, $peaks, $activities)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [new DbalActivities($db), new DbalPeaks($db), new DbalSummitVisits($db), new DbalSummitViews($db)];
        }];
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testKeepsWhatTheMapHasNow(Closure $make): void
    {
        [, $peaks, , $views] = $make();
        $all = new Area(-90.0, 90.0, -180.0, 180.0);
        self::assertNull($peaks->refreshedAt('HU'));
        self::assertSame(0, $peaks->countOf('HU'));

        $peaks->refresh('HU', [TestPeak::of('B', 47.5, 19.0, 437), TestPeak::of('A', 47.6, 19.0)], self::day(1));
        $peaks->refresh('AT', [TestPeak::of('C', 47.2, 13.0)], self::day(1));
        self::assertSame(['A', 'B', 'C'], self::peakNames($peaks->within($all)));
        self::assertSame(['B'], self::peakNames($peaks->within(new Area(47.4, 47.55, 18.9, 19.1))));
        self::assertSame(437, $peaks->within(new Area(47.4, 47.55, 18.9, 19.1))[0]->elevationMeters);

        $peaks->refresh('HU', [TestPeak::of('B', 47.5, 19.0, 440)], self::day(2));
        self::assertSame(['B', 'C'], self::peakNames($peaks->within($all)));
        self::assertSame(440, $peaks->within(new Area(47.4, 47.55, 18.9, 19.1))[0]->elevationMeters);
        self::assertSame(1, $peaks->countOf('HU'));
        self::assertEquals(self::day(2), $peaks->refreshedAt('HU'));
        self::assertSame(
            [['AT', 1], ['HU', 1]],
            array_map(static fn (PeakCountryView $c): array => [$c->country, $c->peaks], $views->countries()),
        );
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testDueAreTheNewestNotCheckedAndThoseWithANewPeakAround(Closure $make): void
    {
        [$activities, $peaks, $visits] = $make();
        $old = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Old');
        $new = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'New');
        $virtual = TestActivity::fromGarmin('3', '2026-12-03T08:00:00Z', 'Virtual', sport: 'virtual_ride');
        foreach ([$old, $new, $virtual] as $activity) {
            $activities->add($activity);
        }
        $due = static fn (int $limit = 10): array => array_map(
            static fn (ActivityId $id): string => $id->asString(),
            $visits->due([], $limit),
        );
        self::assertSame([$new->id->asString(), $old->id->asString()], $due());
        self::assertSame([$new->id->asString()], $due(1));

        $a = TestPeak::of('A', 47.5, 19.0);
        $peaks->refresh('HU', [$a], self::day(1));
        $visits->record($new->id, new Area(47.4, 47.6, 18.9, 19.1), [], self::day(2));
        $visits->record($old->id, null, [], self::day(2));
        self::assertSame([], $due());

        // the same peak again, a higher one, one elsewhere: nothing to check
        $peaks->refresh('HU', [TestPeak::of('A', 47.5, 19.0, 500), TestPeak::of('Far', 48.5, 19.0)], self::day(3));
        self::assertSame([], $due());
        // just outside the activity's area: one to check
        $peaks->refresh('HU', [$a, TestPeak::of('Near', 47.605, 19.0)], self::day(4));
        self::assertSame([$new->id->asString()], $due());
        $visits->record($new->id, new Area(47.4, 47.6, 18.9, 19.1), [], self::day(5));
        self::assertSame([], $due());
        // moved
        $peaks->refresh('HU', [TestPeak::of('A', 47.501, 19.0)], self::day(6));
        self::assertSame([$new->id->asString()], $due());
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testForgetsAnActivity(Closure $make): void
    {
        [$activities, $peaks, $visits, $views] = $make();
        [$a, $b] = [TestPeak::of('A', 47.5, 19.0), TestPeak::of('B', 47.6, 19.0)];
        $peaks->refresh('HU', [$a, $b], self::day(1));
        $ride = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $hike = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Hike');
        foreach ([$ride, $hike] as $activity) {
            $activities->add($activity);
            $visits->record($activity->id, new Area(47.4, 47.6, 18.9, 19.1), [
                self::visit($a, '2026-12-02T09:00:00Z', 5.0),
                self::visit($b, '2026-12-02T10:00:00Z', 5.0),
            ], self::day(2));
        }
        $peaks->refresh('HU', [$a], self::day(3));

        $visits->forget($ride->id);

        self::assertNull($visits->of($ride->id));
        self::assertSame([], self::reached($views, $ride), 'not the peak the map has no more either');
        self::assertCount(2, $visits->of($hike->id) ?? []);
        self::assertEquals([$ride->id], $visits->due([], 10), 'as if it was never checked');
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testAPeakThatIsBackIsLookedForAgain(Closure $make): void
    {
        [$activities, $peaks, $visits] = $make();
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Hike');
        $activities->add($activity);
        $a = TestPeak::of('A', 47.5, 19.0);
        $peaks->refresh('HU', [$a], self::day(1));
        $peaks->refresh('HU', [], self::day(2));
        $visits->record($activity->id, new Area(47.4, 47.6, 18.9, 19.1), [], self::day(3));
        self::assertCount(0, $visits->due([], 10));

        $peaks->refresh('HU', [$a], self::day(4));

        self::assertCount(1, $visits->due([], 10));
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testShowsTheSummitsAndTheirVisits(Closure $make): void
    {
        [$activities, $peaks, $visits, $views] = $make();
        [$first, $second] = [
            TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'First'),
            TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Second'),
        ];
        [$a, $b] = [TestPeak::of('A', 47.5, 19.0, 437), TestPeak::of('B', 47.6, 19.0)];
        $activities->add($first);
        $activities->add($second);
        $peaks->refresh('HU', [$a, $b], self::day(1));
        $area = new Area(47.4, 47.7, 18.9, 19.1);
        $visits->record($first->id, $area, [self::visit($a, '2026-12-01T09:00:00Z', 12.5)], self::day(3));
        $visits->record($second->id, $area, [
            self::visit($b, '2026-12-02T09:00:00Z', 3.0),
            self::visit($a, '2026-12-02T10:00:00Z', 70.0),
        ], self::day(3));

        self::assertSame(
            [['B', null, 1, '02 09', '02 09'], ['A', 437, 2, '01 09', '02 10']],
            array_map(static fn (SummitView $s): array => [
                $s->name,
                $s->elevationMeters,
                $s->visitCount,
                $s->firstVisitAt->format('d H'),
                $s->lastVisitAt->format('d H'),
            ], $views->all()),
        );
        self::assertSame([['B', 3.0], ['A', 70.0]], self::reached($views, $second));
        self::assertEquals([
            self::visit($b, '2026-12-02T09:00:00Z', 3.0),
            self::visit($a, '2026-12-02T10:00:00Z', 70.0),
        ], $visits->of($second->id));
        self::assertSame(
            [$second->id->asString(), $first->id->asString()],
            array_map(static fn (SummitVisitView $v): string => $v->activityId, $views->toSummit($a->id)),
        );
        self::assertNull($visits->of(TestActivity::fromGarmin('9', '2026-12-09T08:00:00Z', 'Not checked')->id));
        self::assertSame([], $views->ofActivity('nope'));
        self::assertSame([], $views->toSummit('node/0'));

        // checked again: in place of the last time
        $visits->record($second->id, $area, [self::visit($b, '2026-12-02T09:00:00Z', 3.0)], self::day(4));
        self::assertSame([['B', 3.0]], self::reached($views, $second));

        // the map loses B: the visit stays, also after another check
        $peaks->refresh('HU', [$a], self::day(5));
        $visits->record($second->id, $area, [], self::day(6));
        self::assertSame([['B', 3.0]], self::reached($views, $second));

        // the activity goes, and its visits with it
        $activities->remove($first->id);
        self::assertSame(['B'], array_map(static fn (SummitView $s): string => $s->name, $views->all()));
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testShowsThePeaksOfACountryReachedAndNot(Closure $make): void
    {
        [$activities, $peaks, $visits, $views] = $make();
        $activities->add($activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Hike'));
        $a = TestPeak::of('A', 47.5, 19.0, 437, 'node/1');
        $b = TestPeak::of('B', 47.6, 19.0, null, 'node/2');
        $gone = TestPeak::of('Gone', 47.55, 19.0, null, 'node/3');
        $pass = TestPeak::of('Pass', 47.5, 19.01, 300, 'node/4', PeakKind::Pass);
        $peaks->refresh('HU', [$gone, $b, $pass, $a], self::day(1));
        $peaks->refresh('AT', [TestPeak::of('C', 47.2, 13.0, null, 'node/5')], self::day(1));
        $visits->record($activity->id, new Area(47.4, 47.7, 18.9, 19.1), [
            self::visit($a, '2026-12-01T09:00:00Z', 5.0),
            self::visit($gone, '2026-12-01T10:00:00Z', 5.0),
        ], self::day(1));
        $peaks->refresh('HU', [$b, $pass, $a], self::day(2));

        self::assertEquals([new PeakView($a, true), new PeakView($b, false)], $views->peaksOf('HU'));
        self::assertSame([], $views->peaksOf('SK'));
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testAPeakOnABorderBelongsToBothCountriesUntilNeitherHasIt(Closure $make): void
    {
        [, $peaks, , $views] = $make();
        $all = new Area(-90.0, 90.0, -180.0, 180.0);
        $border = TestPeak::of('Border', 47.5, 16.4, 884, 'node/1');
        $inner = TestPeak::of('Inner', 47.6, 17.0, null, 'node/2');
        $names = static fn (string $country): array => array_map(
            static fn (PeakView $v): string => $v->peak->name,
            $views->peaksOf($country),
        );
        $peaks->refresh('HU', [$border, $inner], self::day(1));
        $peaks->refresh('AT', [$border], self::day(2));

        self::assertSame([['Border', 'Inner'], ['Border']], [$names('HU'), $names('AT')]);
        self::assertSame(['Border', 'Inner'], self::peakNames($peaks->within($all)));

        $peaks->refresh('AT', [], self::day(3));
        self::assertSame([['Border', 'Inner'], []], [$names('HU'), $names('AT')]);
        self::assertSame(['Border', 'Inner'], self::peakNames($peaks->within($all)));

        $peaks->refresh('HU', [$inner], self::day(4));
        self::assertSame(['Inner'], $names('HU'));
        self::assertSame(['Inner'], self::peakNames($peaks->within($all)));
    }

    /** @param Closure(): array{Activities, Peaks, SummitVisits, SummitViews} $make */
    #[DataProvider('stores')]
    public function testTellsWhereNoPeakIsKnown(Closure $make): void
    {
        [$activities, $peaks, $visits, $views] = $make();
        $near = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Near');
        $far = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Far');
        $indoors = TestActivity::fromGarmin('3', '2026-12-03T08:00:00Z', 'Indoors');
        foreach ([$near, $far, $indoors] as $activity) {
            $activities->add($activity);
        }
        $peaks->refresh('HU', [TestPeak::of('A', 47.5, 19.0)], self::day(1));
        $visits->record($near->id, new Area(47.9, 47.95, 19.0, 19.1), [], self::day(2));
        $visits->record($far->id, new Area(48.1, 48.2, 19.0, 19.1), [], self::day(2));
        $visits->record($indoors->id, null, [], self::day(2));

        self::assertSame([$far->id->asString()], $views->withoutPeaksAround());
    }

    /** @return list<array{string, float}> */
    private static function reached(SummitViews $views, Activity $activity): array
    {
        return array_map(
            static fn (SummitVisitView $v): array => [$v->summit->name, $v->distanceMeters],
            $views->ofActivity($activity->id->asString()),
        );
    }

    private static function visit(Peak $peak, string $at, float $meters): SummitVisit
    {
        return new SummitVisit($peak, new DateTimeImmutable($at), $meters);
    }

    private static function day(int $day): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('2026-12-%02dT12:00:00Z', $day + 10));
    }

    /**
     * @param list<Peak> $peaks
     * @return list<string>
     */
    private static function peakNames(array $peaks): array
    {
        $names = array_map(static fn (Peak $p): string => $p->name, $peaks);
        sort($names);

        return $names;
    }
}
