<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activities;
use App\Domain\ActivityId;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use App\Domain\SentLines;
use App\Domain\Sky;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalActivityWeathers;
use App\Infrastructure\DbalSentLines;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryActivityWeathers;
use App\Infrastructure\InMemorySentLines;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The weather and the lines sent: the same from PostgreSQL and from memory. */
final class ActivityWeathersTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, ActivityWeathers, SentLines}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $activities = new InMemoryActivities();

            return [$activities, new InMemoryActivityWeathers($activities), new InMemorySentLines()];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [new DbalActivities($db), new DbalActivityWeathers($db), new DbalSentLines($db)];
        }];
    }

    /** @param Closure(): array{Activities, ActivityWeathers, SentLines} $make */
    #[DataProvider('stores')]
    public function testDueAreTheNewestNotLookedUpYet(Closure $make): void
    {
        [$activities, $weathers] = $make();
        $now = new DateTimeImmutable('2026-12-10T12:00:00Z');
        $oldest = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'A');
        $known = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'B');
        $without = TestActivity::fromGarmin('3', '2026-12-03T08:00:00Z', 'C');
        $waiting = TestActivity::fromGarmin('4', '2026-12-04T08:00:00Z', 'D');
        $virtual = TestActivity::fromGarmin('5', '2026-12-05T08:00:00Z', 'E', sport: 'virtual_ride');
        $newest = TestActivity::fromGarmin('6', '2026-12-06T08:00:00Z', 'F');
        foreach ([$oldest, $known, $without, $waiting, $virtual, $newest] as $activity) {
            $activities->add($activity);
        }
        $weathers->record($known->id, self::weather());
        $weathers->record($without->id, null);
        $weathers->retryAfter($waiting->id, $now->modify('+1 minute'));

        self::assertSame(self::ids($newest->id, $oldest->id), self::ids(...$weathers->due($now, 9)));
        self::assertSame(self::ids($newest->id), self::ids(...$weathers->due($now, 1)));
        self::assertSame(
            self::ids($newest->id, $waiting->id, $oldest->id),
            self::ids(...$weathers->due($now->modify('+1 minute'), 9)),
        );

        $weathers->record($waiting->id, self::weather());
        self::assertCount(2, $weathers->due($now->modify('+1 day'), 9));
    }

    /** @param Closure(): array{Activities, ActivityWeathers, SentLines} $make */
    #[DataProvider('stores')]
    public function testKeepsTheWeather(Closure $make): void
    {
        [$activities, $weathers] = $make();
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'A');
        $activities->add($activity);
        self::assertNull($weathers->of($activity->id));

        $weathers->record($activity->id, self::weather());
        self::assertEquals(self::weather(), $weathers->of($activity->id));

        $later = new DateTimeImmutable('2026-12-01T10:00:00Z');
        $weathers->retryAfter($activity->id, $later);
        self::assertEquals(self::weather(), $weathers->of($activity->id), 'kept while it is asked again');
        self::assertCount(1, $weathers->due($later, 9));

        $weathers->record($activity->id, null);
        self::assertCount(0, $weathers->due($later, 9));
        self::assertNull($weathers->of($activity->id));

        $weathers->record($activity->id, self::weather());
        $weathers->forget($activity->id);
        self::assertNull($weathers->of($activity->id));
        self::assertCount(1, $weathers->due($later, 9), 'as if it was never looked up');
    }

    /** @param Closure(): array{Activities, ActivityWeathers, SentLines} $make */
    #[DataProvider('stores')]
    public function testKeepsTheLinesLastSent(Closure $make): void
    {
        [$activities, , $sent] = $make();
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'A');
        $activities->add($activity);
        self::assertSame('', $sent->of($activity->id));

        $sent->remember($activity->id, "one\ntwo");
        self::assertSame("one\ntwo", $sent->of($activity->id));

        $sent->remember($activity->id, '');
        self::assertSame('', $sent->of($activity->id));
    }

    private static function weather(): ActivityWeather
    {
        return new ActivityWeather(7.5, 4.2, 11.1, 5.4, 3.6, 8.3, 325, Sky::Rain, false);
    }

    /** @return list<string> */
    private static function ids(ActivityId ...$ids): array
    {
        return array_values(array_map(static fn (ActivityId $id): string => $id->asString(), $ids));
    }
}
