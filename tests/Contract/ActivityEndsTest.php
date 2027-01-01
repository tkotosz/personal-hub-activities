<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activities;
use App\Domain\ActivityEnds;
use App\Domain\ActivityId;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\TrackEnds;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalActivityEnds;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryActivityEnds;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where the activities started and ended, and which of them are still to be read: the same from
 * PostgreSQL and from memory. The routes and when each was over are read back through the overview
 * (ActivityOverviewTest).
 */
final class ActivityEndsTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, ActivityEnds, Closure(ActivityId): mixed}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $activities = new InMemoryActivities();
            $ends = new InMemoryActivityEnds($activities);

            return [$activities, $ends, $ends->forgetEndedAt(...)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [
                new DbalActivities($db),
                new DbalActivityEnds($db),
                static fn (ActivityId $id): int|string => $db->executeStatement(
                    'UPDATE activity_ends SET ended_at = NULL WHERE activity_id = ?',
                    [$id->asString()],
                ),
            ];
        }];
    }

    /** @param Closure(): array{Activities, ActivityEnds, Closure(ActivityId): mixed} $make */
    #[DataProvider('stores')]
    public function testDueAreTheNewestNotReadYet(Closure $make): void
    {
        [$activities, $ends] = $make();
        $oldest = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'A');
        $known = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'B');
        $without = TestActivity::fromGarmin('3', '2026-12-03T08:00:00Z', 'C');
        $newest = TestActivity::fromGarmin('4', '2026-12-04T08:00:00Z', 'D');
        foreach ([$oldest, $known, $without, $newest] as $activity) {
            $activities->add($activity);
        }
        $ends->record($known->id, self::ends(), new Route(['_ibE_seK?gE']), $known->startedAt);
        $ends->record($without->id, null, new Route([]), $without->startedAt);

        self::assertSame(self::ids($newest->id, $oldest->id), self::ids(...$ends->due(9)));
        self::assertSame(self::ids($newest->id), self::ids(...$ends->due(1)));
    }

    /** @param Closure(): array{Activities, ActivityEnds, Closure(ActivityId): mixed} $make */
    #[DataProvider('stores')]
    public function testKeepsTheEnds(Closure $make): void
    {
        [$activities, $ends] = $make();
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'A');
        $activities->add($activity);
        self::assertNull($ends->of($activity->id));

        $ends->record($activity->id, self::ends(), new Route([]), $activity->startedAt);
        self::assertEquals(self::ends(), $ends->of($activity->id));

        $ends->record($activity->id, null, new Route([]), $activity->startedAt);
        self::assertNull($ends->of($activity->id));
    }

    /** @param Closure(): array{Activities, ActivityEnds, Closure(ActivityId): mixed} $make */
    #[DataProvider('stores')]
    public function testOneReadBeforeTheTimeOfItsEndWasKeptIsDueAndKeepsItsEnds(Closure $make): void
    {
        [$activities, $ends, $forgetEndedAt] = $make();
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'A');
        $activities->add($activity);
        $ends->record($activity->id, self::ends(), new Route([]), $activity->startedAt);
        $forgetEndedAt($activity->id);

        self::assertSame(self::ids($activity->id), self::ids(...$ends->due(9)));
        self::assertEquals(self::ends(), $ends->of($activity->id));
    }

    private static function ends(): TrackEnds
    {
        return new TrackEnds(Position::fromTrusted(10.25, 20.5), Position::fromTrusted(-10.75, -20.125));
    }

    /** @return list<string> */
    private static function ids(ActivityId ...$ids): array
    {
        return array_values(array_map(static fn (ActivityId $id): string => $id->asString(), $ids));
    }
}
