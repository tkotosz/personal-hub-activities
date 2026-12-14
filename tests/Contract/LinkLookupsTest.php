<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activities;
use App\Domain\ExternalIds;
use App\Domain\LinkLookups;
use App\Domain\TitlePushes;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalExternalIds;
use App\Infrastructure\DbalLinkLookups;
use App\Infrastructure\DbalTitlePushes;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryExternalIds;
use App\Infrastructure\InMemoryLinkLookups;
use App\Infrastructure\InMemoryTitlePushes;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinkLookupsTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, ExternalIds, TitlePushes, LinkLookups}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static function (): array {
            $activities = new InMemoryActivities();
            $ids = new InMemoryExternalIds();
            $pushes = new InMemoryTitlePushes();

            return [$activities, $ids, $pushes, new InMemoryLinkLookups($activities, $ids, $pushes)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [
                new DbalActivities($db),
                new DbalExternalIds($db),
                new DbalTitlePushes($db),
                new DbalLinkLookups($db),
            ];
        }];
    }

    /** @param Closure(): array{Activities, ExternalIds, TitlePushes, LinkLookups} $make */
    #[DataProvider('stores')]
    public function testDueAreTheNewestWithoutAnIdANameOwedOrALaterRetry(Closure $make): void
    {
        [$activities, $ids, $pushes, $lookups] = $make();
        $now = new DateTimeImmutable('2026-12-13T12:00:00Z');
        $oldest = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'A');
        $known = TestActivity::fromGarmin('2', '2026-12-02T08:00:00Z', 'B');
        $owed = TestActivity::fromGarmin('3', '2026-12-03T08:00:00Z', 'C');
        $waiting = TestActivity::fromGarmin('4', '2026-12-04T08:00:00Z', 'D');
        $retryDue = TestActivity::fromGarmin('5', '2026-12-05T08:00:00Z', 'E');
        $newest = TestActivity::fromGarmin('6', '2026-12-06T08:00:00Z', 'F');
        foreach ([$oldest, $known, $owed, $waiting, $retryDue, $newest] as $a) {
            $activities->add($a);
        }
        $ids->remember($known->id, 'strava', '111');
        $pushes->owe($owed->id, 'strava');
        $lookups->notFound($waiting->id, 'strava', $now->modify('+1 hour'));
        $lookups->notFound($retryDue->id, 'strava', $now->modify('-1 minute'));

        self::assertSame(
            [$newest->id->asString(), $retryDue->id->asString(), $oldest->id->asString()],
            array_map(static fn ($id): string => $id->asString(), $lookups->due('strava', $now, 10)),
        );
        self::assertSame(
            [$newest->id->asString()],
            array_map(static fn ($id): string => $id->asString(), $lookups->due('strava', $now, 1)),
        );
        // another target has its own ids and lookups
        self::assertCount(6, $lookups->due('ridewithgps', $now, 10));

        $lookups->notFound($waiting->id, 'strava', $now->modify('-1 hour'));
        self::assertCount(4, $lookups->due('strava', $now, 10));

        // not there: never due again, also after a retry time was set
        $lookups->notThere($retryDue->id, 'strava');
        $lookups->notThere($newest->id, 'strava');
        self::assertSame(
            [$waiting->id->asString(), $oldest->id->asString()],
            array_map(static fn ($id): string => $id->asString(), $lookups->due('strava', $now->modify('+1 year'), 10)),
        );
    }
}
