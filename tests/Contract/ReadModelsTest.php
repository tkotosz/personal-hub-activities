<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ActivityTotals\ReadModel\Totals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\ActivityTotals\ReadModel\TotalsRow;
use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListActivities\ReadModel\ActivityViews;
use App\Domain\Activities;
use App\Domain\ExternalIds;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalActivityViews;
use App\Infrastructure\DbalExternalIds;
use App\Infrastructure\DbalTotals;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryActivityEnds;
use App\Infrastructure\InMemoryActivityViews;
use App\Infrastructure\InMemoryExternalIds;
use App\Infrastructure\InMemorySiteActivities;
use App\Infrastructure\InMemoryTotals;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The read models show what the store keeps, the same from PostgreSQL and from memory. */
final class ReadModelsTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, ActivityViews, Totals, ExternalIds}}> */
    public static function readModels(): iterable
    {
        yield 'in memory' => [static function (): array {
            $store = new InMemoryActivities();
            $ids = new InMemoryExternalIds();

            $site = new InMemorySiteActivities($store, new InMemoryActivityEnds($store));

            return [$store, new InMemoryActivityViews($store, $ids, $site), new InMemoryTotals($store), $ids];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [new DbalActivities($db), new DbalActivityViews($db), new DbalTotals($db), new DbalExternalIds($db)];
        }];
    }

    /** @param Closure(): array{Activities, ActivityViews, Totals, ExternalIds} $make */
    #[DataProvider('readModels')]
    public function testShowsTheIdsElsewhere(Closure $make): void
    {
        [$store, $views, , $ids] = $make();
        $known = TestActivity::fromGarmin('1', '2026-01-05T08:00:00Z', 'Known');
        $unknown = TestActivity::fromGarmin('2', '2026-01-06T08:00:00Z', 'Unknown');
        $store->add($known);
        $store->add($unknown);
        $ids->remember($known->id, ExternalIds::STRAVA, '456');
        $ids->remember($known->id, ExternalIds::RIDEWITHGPS, '78');

        $one = $views->one($known->id->asString());
        self::assertNotNull($one);
        self::assertSame(['456', '78'], [$one->stravaId, $one->rideWithGpsId]);
        $page = $views->page(new ActivityFilter(), 10, null);
        self::assertSame(
            [[null, null], ['456', '78']],
            array_map(static fn (ActivityView $v): array => [$v->stravaId, $v->rideWithGpsId], $page->nodes),
        );
    }

    /** @param Closure(): array{Activities, ActivityViews, Totals, ExternalIds} $make */
    #[DataProvider('readModels')]
    public function testPagesNewestFirstWithFilters(Closure $make): void
    {
        [$store, $views] = $make();
        foreach (['1' => '2026-01-05', '2' => '2026-01-06', '3' => '2026-01-07', '4' => '2026-01-08'] as $id => $day) {
            $store->add(TestActivity::fromGarmin(
                (string) $id,
                $day . 'T08:00:00Z',
                'Activity ' . $id,
                sport: $id === 3 ? 'running' : 'cycling',
            ));
        }

        $first = $views->page(new ActivityFilter(), 2, null);
        self::assertSame(['Activity 4', 'Activity 3'], self::names($first->nodes));
        self::assertTrue($first->hasNextPage);
        self::assertSame(4, $first->totalCount);
        $second = $views->page(new ActivityFilter(), 2, $first->nodes[1]->id);
        self::assertSame(['Activity 2', 'Activity 1'], self::names($second->nodes));
        self::assertFalse($second->hasNextPage);

        $cycling = $views->page(
            new ActivityFilter(
                new DateTimeImmutable('2026-01-06T00:00:00Z'),
                new DateTimeImmutable('2026-01-08T00:00:00Z'),
                'Cycling',
            ),
            10,
            null,
        );
        self::assertSame(['Activity 2'], self::names($cycling->nodes));
        self::assertSame(1, $cycling->totalCount);

        self::assertSame('Activity 3', $views->one($first->nodes[1]->id)?->name);
        self::assertNull($views->one('not-an-id'));
    }

    /** @param Closure(): array{Activities, ActivityViews, Totals, ExternalIds} $make */
    #[DataProvider('readModels')]
    public function testSumsByEveryGroup(Closure $make): void
    {
        [$store, , $totals] = $make();
        $store->add(TestActivity::fromGarmin(
            '1',
            '2025-12-29T08:00:00Z',
            'A',
            meters: 1000.0,
            seconds: 60,
            climb: 10.0,
        ));
        $store->add(TestActivity::fromGarmin(
            '2',
            '2026-01-02T08:00:00Z',
            'B',
            meters: 2000.0,
            seconds: 120,
            climb: null,
        ));
        $store->add(TestActivity::fromGarmin(
            '3',
            '2026-01-20T08:00:00Z',
            'C',
            sport: 'running',
            meters: 500.0,
            seconds: 30,
            climb: 5.0,
        ));

        self::assertSame(
            [['2026', 2, 2500.0, 150, 5.0], ['2025', 1, 1000.0, 60, 10.0]],
            self::rows($totals->totals(new ActivityFilter(), TotalsGroup::Year)),
        );
        self::assertSame(
            ['2026-01', '2025-12'],
            array_column(self::rows($totals->totals(new ActivityFilter(), TotalsGroup::Month)), 0),
        );
        // 2025-12-29 and 2026-01-02 are in ISO week 2026-W01
        self::assertSame(
            [['2026-W04', 1, 500.0, 30, 5.0], ['2026-W01', 2, 3000.0, 180, 10.0]],
            self::rows($totals->totals(new ActivityFilter(), TotalsGroup::Week)),
        );
        self::assertSame(
            ['cycling', 'running'],
            array_column(self::rows($totals->totals(new ActivityFilter(), TotalsGroup::Sport)), 0),
        );
        self::assertSame(
            [['all', 3, 3500.0, 210, 15.0]],
            self::rows($totals->totals(new ActivityFilter(), TotalsGroup::All)),
        );
    }

    /**
     * @param list<ActivityView> $views
     * @return list<string>
     */
    private static function names(array $views): array
    {
        return array_map(static fn (ActivityView $v): string => $v->name, $views);
    }

    /**
     * @param list<TotalsRow> $rows
     * @return list<array{string, int, float, int, float}>
     */
    private static function rows(array $rows): array
    {
        return array_map(
            static fn (TotalsRow $r): array => [
                $r->key,
                $r->count,
                $r->distanceMeters,
                $r->durationSeconds,
                $r->elevationGainMeters,
            ],
            $rows,
        );
    }
}
