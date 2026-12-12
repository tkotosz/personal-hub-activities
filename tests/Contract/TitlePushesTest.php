<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activities;
use App\Domain\PendingPush;
use App\Domain\TitlePushes;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalTitlePushes;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryTitlePushes;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TitlePushesTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, TitlePushes}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): array => [new InMemoryActivities(), new InMemoryTitlePushes()]];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [new DbalActivities($db), new DbalTitlePushes($db)];
        }];
    }

    /** @param Closure(): array{Activities, TitlePushes} $make */
    #[DataProvider('stores')]
    public function testOwedPushesAreDueUntilDoneOrPutOff(Closure $make): void
    {
        [$activities, $pushes] = $make();
        $a = TestActivity::fromGarmin('1', '2026-12-10T08:00:00Z', 'A');
        $b = TestActivity::fromGarmin('2', '2026-12-10T09:00:00Z', 'B');
        $activities->add($a);
        $activities->add($b);
        $now = new DateTimeImmutable('2026-12-12T12:00:00Z');

        $pushes->owe($a->id, 'strava');
        $pushes->owe($b->id, 'strava');
        $pushes->owe($a->id, 'ridewithgps');
        self::assertSame(
            [[$a->id->asString(), 'strava'], [$b->id->asString(), 'strava'], [$a->id->asString(), 'ridewithgps']],
            self::keys($pushes->due($now, 10)),
        );
        self::assertCount(1, $pushes->due($now, 1));

        $pushes->retryAfter($a->id, 'strava', $now->modify('+15 minutes'), 'not-there-yet');
        $pushes->done($b->id, 'strava');
        self::assertSame([[$a->id->asString(), 'ridewithgps']], self::keys($pushes->due($now, 10)));
        self::assertSame(
            [[$a->id->asString(), 'strava'], [$a->id->asString(), 'ridewithgps']],
            self::keys($pushes->due($now->modify('+15 minutes'), 10)),
            'oldest owed first',
        );

        $pending = $pushes->pendingFor($a->id);
        usort($pending, static fn (PendingPush $x, PendingPush $y): int => strcmp($x->target, $y->target));
        self::assertSame(1, $pending[1]->attempts);
        self::assertSame('not-there-yet', $pending[1]->lastError);
        self::assertSame('2026-12-12T12:15:00+00:00', $pending[1]->nextAttemptAt?->format('c'));

        // owed again: the waiting starts over
        $pushes->owe($a->id, 'strava');
        self::assertContains([$a->id->asString(), 'strava'], self::keys($pushes->due($now, 10)));
    }

    /**
     * @param list<PendingPush> $pushes
     * @return list<array{string, string}>
     */
    private static function keys(array $pushes): array
    {
        return array_map(static fn (PendingPush $p): array => [$p->activity->asString(), $p->target], $pushes);
    }
}
