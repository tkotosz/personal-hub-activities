<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownViews;
use App\Application\ListTowns\ReadModel\TownVisitView;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\Area;
use App\Domain\Position;
use App\Domain\Town;
use App\Domain\Towns;
use App\Domain\TownVisit;
use App\Domain\TownVisits;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalTowns;
use App\Infrastructure\DbalTownViews;
use App\Infrastructure\DbalTownVisits;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryTowns;
use App\Infrastructure\InMemoryTownViews;
use App\Infrastructure\InMemoryTownVisits;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use App\Tests\TestTown;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The towns, the visits and what is read of them: the same from PostgreSQL and from memory. */
final class TownsTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, Towns, TownVisits, TownViews}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $activities = new InMemoryActivities();
            $towns = new InMemoryTowns();
            $visits = new InMemoryTownVisits($activities, $towns);

            return [$activities, $towns, $visits, new InMemoryTownViews($visits, $towns)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [new DbalActivities($db), new DbalTowns($db), new DbalTownVisits($db), new DbalTownViews($db)];
        }];
    }

    /** @param Closure(): array{Activities, Towns, TownVisits, TownViews} $make */
    #[DataProvider('stores')]
    public function testKeepsWhatTheMapHasNow(Closure $make): void
    {
        [, $towns, , $views] = $make();
        $all = new Area(-90.0, 90.0, -180.0, 180.0);
        self::assertNull($towns->refreshedAt('HU'));
        self::assertSame(0, $towns->countOf('HU'));

        $a = TestTown::of('A', 47.5, 47.6, 19.0, 19.1);
        $towns->refresh('HU', [$a, TestTown::of('B', 47.6, 47.7, 19.0, 19.1)], self::day(1));
        $towns->refresh('AT', [TestTown::of('C', 48.0, 48.1, 13.0, 13.1)], self::day(1));
        self::assertSame(['A', 'B', 'C'], self::names($towns->within($all)));
        self::assertEquals([$a], $towns->within(new Area(47.4, 47.55, 19.05, 19.2)));
        self::assertSame([], $towns->within(new Area(47.4, 47.7, 19.2, 19.3)));

        $towns->refresh('HU', [$a], self::day(2));
        self::assertSame(['A', 'C'], self::names($towns->within($all)));
        self::assertSame(1, $towns->countOf('HU'));
        self::assertEquals(self::day(2), $towns->refreshedAt('HU'));
        self::assertSame(
            [['AT', 1], ['HU', 1]],
            array_map(static fn (TownCountryView $c): array => [$c->country, $c->towns], $views->countries()),
        );
    }

    /** @param Closure(): array{Activities, Towns, TownVisits, TownViews} $make */
    #[DataProvider('stores')]
    public function testDueAreTheNewestNotCheckedAndThoseWithAChangedTown(Closure $make): void
    {
        [$activities, $towns, $visits] = $make();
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

        $area = new Area(47.52, 47.58, 19.02, 19.08);
        $a = TestTown::of('A', 47.5, 47.6, 19.0, 19.1);
        $far = TestTown::of('Far', 48.5, 48.6, 19.0, 19.1);
        $towns->refresh('HU', [$a], self::day(1));
        $visits->record($new->id, $area, [], self::day(2));
        $visits->record($old->id, null, [], self::day(2));
        self::assertSame([], $due());

        // the same town again, one elsewhere: nothing to check
        $towns->refresh('HU', [$a, $far], self::day(3));
        self::assertSame([], $due());
        // its border changed
        $towns->refresh('HU', [TestTown::of('A', 47.5, 47.61, 19.0, 19.1), $far], self::day(4));
        self::assertSame([$new->id->asString()], $due());
        $visits->record($new->id, $area, [], self::day(5));
        self::assertSame([], $due());
        // its center moved
        $moved = TestTown::of('A', 47.5, 47.61, 19.0, 19.1)->withCenter(Position::fromTrusted(47.52, 19.02));
        $towns->refresh('HU', [$moved, $far], self::day(5)->modify('+1 hour'));
        self::assertSame([$new->id->asString()], $due());
        $visits->record($new->id, $area, [], self::day(5)->modify('+2 hours'));
        // gone, and back
        $towns->refresh('HU', [$far], self::day(6));
        self::assertSame([], $due());
        $towns->refresh('HU', [TestTown::of('A', 47.5, 47.61, 19.0, 19.1), $far], self::day(7));
        self::assertSame([$new->id->asString()], $due());
    }

    /** @param Closure(): array{Activities, Towns, TownVisits, TownViews} $make */
    #[DataProvider('stores')]
    public function testForgetsAnActivity(Closure $make): void
    {
        [$activities, $towns, $visits, $views] = $make();
        [$a, $b] = [TestTown::of('A', 47.5, 47.6, 19.0, 19.1), TestTown::of('B', 47.6, 47.7, 19.0, 19.1)];
        $towns->refresh('HU', [$a, $b], self::day(1));
        $ride = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $hike = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Hike');
        foreach ([$ride, $hike] as $activity) {
            $activities->add($activity);
            $visits->record($activity->id, new Area(47.5, 47.7, 19.0, 19.1), [
                self::visit($a, '2026-12-02T09:00:00Z'),
                self::visit($b, '2026-12-02T10:00:00Z'),
            ], self::day(2));
        }
        $towns->refresh('HU', [$a], self::day(3));

        $visits->forget($ride->id);

        self::assertNull($visits->of($ride->id));
        self::assertSame([], self::entered($views, $ride), 'not the town the map has no more either');
        self::assertCount(2, $visits->of($hike->id) ?? []);
        self::assertEquals([$ride->id], $visits->due([], 10), 'as if it was never checked');
    }

    /** @param Closure(): array{Activities, Towns, TownVisits, TownViews} $make */
    #[DataProvider('stores')]
    public function testTellsUntilWhenEveryActivityWasChecked(Closure $make): void
    {
        [$activities, , $visits] = $make();
        $first = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'First');
        $second = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Second');
        $virtual = TestActivity::fromGarmin('3', '2026-11-01T08:00:00Z', 'Virtual', sport: 'virtual_ride');
        foreach ([$first, $second, $virtual] as $activity) {
            $activities->add($activity);
        }
        $visits->record($second->id, null, [], self::day(1));
        self::assertFalse($visits->checkedUntil($second->startedAt, []));
        self::assertFalse($visits->checkedUntil($first->startedAt, []));
        self::assertTrue($visits->checkedUntil($first->startedAt->modify('-1 second'), []));
        self::assertTrue($visits->checkedUntil($second->startedAt, ['cycling']));
        $visits->record($first->id, null, [], self::day(1));
        self::assertTrue($visits->checkedUntil($second->startedAt, []));
    }

    /** @param Closure(): array{Activities, Towns, TownVisits, TownViews} $make */
    #[DataProvider('stores')]
    public function testCountsAndRemembersTheTowns(Closure $make): void
    {
        [$activities, $towns, $visits] = $make();
        $a = TestTown::of('A', 47.5, 47.6, 19.0, 19.1);
        $b = TestTown::of('B', 47.6, 47.7, 19.0, 19.1);
        $c = TestTown::of('C', 47.7, 47.8, 19.0, 19.1);
        $towns->refresh('HU', [$a, $b, $c], self::day(1));
        $rides = [
            ['1', '2026-12-01T08:00:00Z', 'cycling', [$c]],
            ['2', '2026-12-02T08:00:00Z', 'cycling', [$a, $b]],
            ['3', '2026-12-03T08:00:00Z', 'hiking', [$c]],
            ['4', '2026-12-04T08:00:00Z', 'virtual_ride', [$a]],
        ];
        foreach ($rides as [$id, $start, $sport, $entered]) {
            $activities->add($activity = TestActivity::fromGarmin($id, $start, 'Riverton', sport: $sport));
            $visits->record($activity->id, new Area(47.4, 47.8, 19.0, 19.1), array_map(
                static fn (Town $town): TownVisit => self::visit($town, $start),
                $entered,
            ), self::day(1));
        }
        $count = static fn (string $from, string $to, string ...$sports): int => $visits->countReached(
            ['walking', ...array_values($sports)],
            new DateTimeImmutable($from),
            new DateTimeImmutable($to),
        );

        self::assertSame(2, $count('2026-12-02T08:00:00Z', '2026-12-04T08:00:00Z', 'cycling', 'virtual_ride'));
        self::assertSame(3, $count('2026-12-01T00:00:00Z', '2026-12-31T00:00:00Z', 'cycling'));
        self::assertSame(1, $count('2026-12-01T00:00:00Z', '2026-12-31T00:00:00Z', 'hiking'));
        self::assertSame(0, $count('2026-12-01T00:00:00Z', '2026-12-31T00:00:00Z'));
        self::assertTrue($visits->reachedBefore($a->id, new DateTimeImmutable('2026-12-04T08:00:00Z')));
        self::assertFalse($visits->reachedBefore($a->id, new DateTimeImmutable('2026-12-02T08:00:00Z')));

        // only inside the border
        $activities->add($activity = TestActivity::fromGarmin('5', '2026-12-05T08:00:00Z', 'By', sport: 'running'));
        $visits->record($activity->id, null, [self::passing($b, '2026-12-05T08:00:00Z')], self::day(1));
        self::assertSame(0, $count('2026-12-01T00:00:00Z', '2026-12-31T00:00:00Z', 'running'));
    }

    /** @param Closure(): array{Activities, Towns, TownVisits, TownViews} $make */
    #[DataProvider('stores')]
    public function testShowsTheTownsAndTheirVisits(Closure $make): void
    {
        [$activities, $towns, $visits, $views] = $make();
        $first = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'First');
        $second = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Second');
        $a = TestTown::of('A', 47.5, 47.6, 19.0, 19.1);
        $b = TestTown::of('B', 47.6, 47.7, 19.0, 19.1);
        $activities->add($first);
        $activities->add($second);
        $towns->refresh('HU', [$a, $b], self::day(1));
        $area = new Area(47.5, 47.7, 19.0, 19.1);
        $visits->record($first->id, $area, [self::visit($a, '2026-12-01T09:00:00Z')], self::day(3));
        $visits->record($second->id, $area, [
            self::visit($b, '2026-12-02T09:00:00Z'),
            self::visit($a, '2026-12-02T10:00:00Z'),
        ], self::day(3));

        self::assertEquals([
            new TownVisitView($b->id, 'B', 'HU', new DateTimeImmutable('2026-12-02T09:00:00Z'), true),
            new TownVisitView($a->id, 'A', 'HU', new DateTimeImmutable('2026-12-02T10:00:00Z'), false),
        ], $views->ofActivity($second->id->asString()));
        self::assertEquals(
            [new TownVisitView($a->id, 'A', 'HU', new DateTimeImmutable('2026-12-01T09:00:00Z'), true)],
            $views->ofActivity($first->id->asString()),
        );
        self::assertEquals([
            self::visit($b, '2026-12-02T09:00:00Z'),
            self::visit($a, '2026-12-02T10:00:00Z'),
        ], $visits->of($second->id));
        self::assertNull($visits->of(TestActivity::fromGarmin('9', '2026-12-09T08:00:00Z', 'Not checked')->id));
        self::assertSame([], $views->ofActivity('nope'));

        // checked again: in place of the last time
        $visits->record($second->id, $area, [self::visit($b, '2026-12-02T09:00:00Z')], self::day(4));
        self::assertSame(['B'], self::entered($views, $second));

        // the map loses B: the visit stays, also after another check
        $towns->refresh('HU', [$a], self::day(5));
        $visits->record($second->id, $area, [], self::day(6));
        self::assertSame(['B'], self::entered($views, $second));

        // the activity goes, and its visits with it
        $activities->remove($first->id);
        self::assertSame([], self::entered($views, $first));
        self::assertSame(['B'], self::entered($views, $second));
    }

    /** @param Closure(): array{Activities, Towns, TownVisits, TownViews} $make */
    #[DataProvider('stores')]
    public function testTellsTheTownsReachedFromThoseOnlyPassed(Closure $make): void
    {
        [$activities, $towns, $visits, $views] = $make();
        $first = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'First');
        $second = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Second');
        $a = TestTown::of('A', 47.5, 47.6, 19.0, 19.1);
        $b = TestTown::of('B', 47.6, 47.7, 19.0, 19.1);
        $activities->add($first);
        $activities->add($second);
        $towns->refresh('HU', [$a, $b], self::day(1));
        $passing = [self::passing($a, '2026-12-01T09:00:00Z'), self::passing($b, '2026-12-01T10:00:00Z')];
        $visits->record($first->id, null, $passing, self::day(3));
        $reaching = self::passing($a, '2026-12-02T09:00:00Z')->reached(new DateTimeImmutable('2026-12-02T10:00:00Z'));
        $visits->record($second->id, null, [$reaching], self::day(3));

        self::assertSame([], self::entered($views, $first));
        self::assertSame(['A'], self::entered($views, $second));
        self::assertTrue($views->ofActivity($second->id->asString())[0]->isFirst);
        self::assertEquals([$reaching], $visits->of($second->id));
        self::assertFalse($visits->reachedBefore($a->id, new DateTimeImmutable('2026-12-02T10:00:00Z')));
        self::assertTrue($visits->reachedBefore($a->id, new DateTimeImmutable('2026-12-02T10:00:01Z')));
    }

    /** @return list<string> */
    private static function entered(TownViews $views, Activity $activity): array
    {
        return array_map(
            static fn (TownVisitView $v): string => $v->name,
            $views->ofActivity($activity->id->asString()),
        );
    }

    private static function visit(Town $town, string $at): TownVisit
    {
        return new TownVisit($town->id, $town->name, new DateTimeImmutable($at), new DateTimeImmutable($at));
    }

    private static function passing(Town $town, string $at): TownVisit
    {
        return new TownVisit($town->id, $town->name, new DateTimeImmutable($at), null);
    }

    private static function day(int $day): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('2026-12-%02dT12:00:00Z', $day + 10));
    }

    /**
     * @param list<Town> $towns
     * @return list<string>
     */
    private static function names(array $towns): array
    {
        $names = array_map(static fn (Town $t): string => $t->name, $towns);
        sort($names);

        return $names;
    }
}
