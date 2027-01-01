<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ActivityOverview\ReadModel\Overview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Application\ListActivities\ReadModel\ActivityViews;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityEnds;
use App\Domain\Route;
use App\Domain\SiteActivities;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalActivityEnds;
use App\Infrastructure\DbalActivityViews;
use App\Infrastructure\DbalOverview;
use App\Infrastructure\DbalSiteActivities;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryActivityEnds;
use App\Infrastructure\InMemoryActivityViews;
use App\Infrastructure\InMemoryExternalIds;
use App\Infrastructure\InMemoryOverview;
use App\Infrastructure\InMemorySiteActivities;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which activities are kept off the owner's site, and the routes of the others: the same from
 * PostgreSQL and from memory.
 *
 * @phpstan-type Stores array{Activities, ActivityEnds, SiteActivities, Overview, ActivityViews}
 */
final class SiteActivitiesTest extends TestCase
{
    /** @return iterable<string, array{Closure(): Stores}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $activities = new InMemoryActivities();
            $ends = new InMemoryActivityEnds($activities);
            $site = new InMemorySiteActivities($activities, $ends);
            $views = new InMemoryActivityViews($activities, new InMemoryExternalIds(), $site);

            return [$activities, $ends, $site, new InMemoryOverview($activities, $ends, $site), $views];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [
                new DbalActivities($db),
                new DbalActivityEnds($db),
                new DbalSiteActivities($db),
                new DbalOverview($db),
                new DbalActivityViews($db),
            ];
        }];
    }

    /** @param Closure(): Stores $make */
    #[DataProvider('stores')]
    public function testKeepsTheOwnersChoice(Closure $make): void
    {
        [$activities, , $site, $overview, $views] = $make();
        $off = TestActivity::fromGarmin('1', '2026-12-02T08:00:00Z', 'Lantern Way');
        $other = TestActivity::fromGarmin('2', '2026-12-01T08:00:00Z', 'Owl Rock');
        $activities->add($off);
        $activities->add($other);
        $marks = static fn (): array => [
            [$site->isKeptOff($off->id), $site->isKeptOff($other->id)],
            array_map(static fn (OverviewRow $row): bool => $row->isOffSite, $overview->all(withRoutes: false)),
            [$views->one($off->id->asString())?->isOffSite, $views->one($other->id->asString())?->isOffSite],
        ];

        self::assertSame([[false, false], [false, false], [false, false]], $marks());
        self::assertTrue($site->keepOff($off->id, true));
        self::assertFalse($site->keepOff($off->id, true));
        self::assertSame([[true, false], [true, false], [true, false]], $marks());

        // a new name from Garmin says nothing about it
        $activities->update($off);
        self::assertTrue($site->isKeptOff($off->id));

        self::assertTrue($site->keepOff($off->id, false));
        self::assertFalse($site->keepOff($off->id, false));
        self::assertSame([[false, false], [false, false], [false, false]], $marks());
    }

    /** @param Closure(): Stores $make */
    #[DataProvider('stores')]
    public function testAnActivityTheHubDoesNotHaveIsNotKeptOff(Closure $make): void
    {
        [, , $site] = $make();
        $unknown = TestActivity::fromGarmin('1', '2026-12-02T08:00:00Z', 'Lantern Way');

        self::assertFalse($site->keepOff($unknown->id, true));
        self::assertFalse($site->isKeptOff($unknown->id));
    }

    /** @param Closure(): Stores $make */
    #[DataProvider('stores')]
    public function testGivesTheRoutesOfTheOthers(Closure $make): void
    {
        [$activities, $ends, $site] = $make();
        $add = static function (
            string $id,
            string $line,
            string $start,
            string $sport = 'cycling',
            string $end = '+1 hour',
        ) use (
            $activities,
            $ends,
        ): Activity {
            $activity = TestActivity::fromGarmin($id, $start, 'Activity ' . $id, sport: $sport);
            $activities->add($activity);
            $route = new Route($line === '' ? [] : explode(' ', $line));
            $ends->record($activity->id, null, $route, $activity->startedAt->modify($end));

            return $activity;
        };
        $add('1', 'one two', '2026-12-01T08:00:00Z');
        $add('2', 'just-ended', '2026-12-02T07:00:00Z', 'hiking');
        $add('3', 'ended-a-second-later', '2026-12-02T07:00:01Z');
        $add('4', 'virtual', '2026-12-01T10:00:00Z', 'virtual_ride');
        $add('5', '', '2026-12-01T12:00:00Z');
        $site->keepOff($add('6', 'kept-off', '2026-12-01T14:00:00Z')->id, true);
        // an hour by its duration, and paused all night
        $add('8', 'ended-later', '2026-12-01T09:00:00Z', end: '+24 hours');
        $activities->add(TestActivity::fromGarmin('7', '2026-12-01T16:00:00Z', 'Not read yet'));

        $until = new DateTimeImmutable('2026-12-02T08:00:00Z');
        self::assertSame(
            [['just-ended'], ['one', 'two']],
            self::sorted($site->routes($until, ['virtual_ride'])),
        );
        self::assertSame(
            [['just-ended'], ['one', 'two'], ['virtual']],
            self::sorted($site->routes($until, [])),
        );
    }

    /**
     * @param iterable<list<string>> $routes
     * @return list<list<string>>
     */
    private static function sorted(iterable $routes): array
    {
        $all = [];
        foreach ($routes as $route) {
            $all[] = $route;
        }
        usort($all, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $all;
    }
}
