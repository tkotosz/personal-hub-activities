<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ActivityOverview\ReadModel\Overview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Domain\Activities;
use App\Domain\ActivityEnds;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\TrackEnds;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalActivityEnds;
use App\Infrastructure\DbalOverview;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryActivityEnds;
use App\Infrastructure\InMemoryOverview;
use App\Infrastructure\InMemorySiteActivities;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every activity with its ends and route: the same from PostgreSQL and from memory. */
final class ActivityOverviewTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, ActivityEnds, Overview}}> */
    public static function overviews(): iterable
    {
        yield 'in memory' => [static function (): array {
            $activities = new InMemoryActivities();
            $ends = new InMemoryActivityEnds($activities);

            $site = new InMemorySiteActivities($activities, $ends);

            return [$activities, $ends, new InMemoryOverview($activities, $ends, $site)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [new DbalActivities($db), new DbalActivityEnds($db), new DbalOverview($db)];
        }];
    }

    /** @param Closure(): array{Activities, ActivityEnds, Overview} $make */
    #[DataProvider('overviews')]
    public function testShowsWhatTheStoresKeep(Closure $make): void
    {
        [$activities, $ends, $overview] = $make();
        $activity = TestActivity::fromGarmin(
            '1',
            '2026-12-01T08:00:00Z',
            'Coffee ride',
            meters: 1234.5,
            seconds: 678,
            climb: null,
        );
        $activities->add($activity);
        $went = new TrackEnds(Position::fromTrusted(10.25, 20.5), Position::fromTrusted(-10.75, -20.125));
        // a backslash, a brace and a backtick are characters of the encoding too
        $lines = ['_p~iF~ps|U_ulLnnqC_mqNvxq`@', '\\{}`~'];
        $ends->record($activity->id, $went, new Route($lines), new DateTimeImmutable('2026-12-02T18:00:00.5Z'));

        $row = new OverviewRow(
            $activity->id->asString(),
            'Coffee ride',
            'cycling',
            $activity->startedAt,
            678,
            1234.5,
            null,
            $went,
            $lines,
            false,
            new DateTimeImmutable('2026-12-02T18:00:00.5Z'),
        );
        self::assertEquals([$row], $overview->all(withRoutes: true));
    }

    /** @param Closure(): array{Activities, ActivityEnds, Overview} $make */
    #[DataProvider('overviews')]
    public function testListsEveryActivityNewestFirst(Closure $make): void
    {
        [$activities, , $overview] = $make();
        foreach (['1' => '2026-12-02', '2' => '2026-12-03', '3' => '2026-12-01'] as $id => $day) {
            $activities->add(TestActivity::fromGarmin((string) $id, $day . 'T08:00:00Z', $day));
        }

        self::assertSame(
            ['2026-12-03', '2026-12-02', '2026-12-01'],
            array_map(static fn (OverviewRow $row): string => $row->name, $overview->all(withRoutes: false)),
        );
    }

    /** @param Closure(): array{Activities, ActivityEnds, Overview} $make */
    #[DataProvider('overviews')]
    public function testTellsAnEmptyRouteFromOneNotReadYet(Closure $make): void
    {
        [$activities, $ends, $overview] = $make();
        $activities->add(TestActivity::fromGarmin('1', '2026-12-04T08:00:00Z', 'Not read yet'));
        $indoors = TestActivity::fromGarmin('2', '2026-12-03T08:00:00Z', 'Indoors');
        $activities->add($indoors);
        $ends->record($indoors->id, null, new Route([]), $indoors->startedAt->modify('+5 hours'));
        $activities->add(TestActivity::fromGarmin('3', '2026-12-02T08:00:00Z', 'Without a file', manual: true));
        $read = TestActivity::fromGarmin('4', '2026-12-01T08:00:00Z', 'Read');
        $activities->add($read);
        $ends->record($read->id, null, new Route(['_ibE_seK?gE']), $read->startedAt->modify('+6 hours'));

        self::assertSame(
            ['Not read yet' => null, 'Indoors' => [], 'Without a file' => [], 'Read' => ['_ibE_seK?gE']],
            self::routes($overview->all(withRoutes: true)),
        );
        self::assertSame(
            ['Not read yet' => null, 'Indoors' => null, 'Without a file' => null, 'Read' => null],
            self::routes($overview->all(withRoutes: false)),
        );
        // one without a file is never read: only its duration, an hour, says when it was over
        self::assertSame([null, '2026-12-03 13:00', '2026-12-02 09:00', '2026-12-01 14:00'], array_map(
            static fn (OverviewRow $row): ?string => $row->endedAt?->format('Y-m-d H:i'),
            $overview->all(withRoutes: false),
        ));
    }

    /** @param Closure(): array{Activities, ActivityEnds, Overview} $make */
    #[DataProvider('overviews')]
    public function testGivesTheRouteOfOne(Closure $make): void
    {
        [$activities, $ends, $overview] = $make();
        $unread = TestActivity::fromGarmin('1', '2026-12-03T08:00:00Z', 'Not read yet');
        $manual = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'Without a file', manual: true);
        $read = TestActivity::fromGarmin('3', '2026-12-01T08:00:00Z', 'Read');
        foreach ([$unread, $manual, $read] as $activity) {
            $activities->add($activity);
        }
        $ends->record($read->id, null, new Route(['_ibE_seK?gE', '\\{}`~']), $read->startedAt);

        self::assertSame(['_ibE_seK?gE', '\\{}`~'], $overview->routeOf($read->id));
        self::assertSame([], $overview->routeOf($manual->id));
        self::assertNull($overview->routeOf($unread->id));
        self::assertNull($overview->routeOf(TestActivity::fromGarmin('4', '2026-12-01T08:00:00Z', 'Not kept')->id));
    }

    /**
     * @param list<OverviewRow> $rows
     * @return array<string, ?list<string>> by name
     */
    private static function routes(array $rows): array
    {
        return array_column($rows, 'route', 'name');
    }
}
