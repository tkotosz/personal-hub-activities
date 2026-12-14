<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activities;
use App\Domain\ExternalIds;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalExternalIds;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryExternalIds;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExternalIdsTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{Activities, ExternalIds}}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): array => [new InMemoryActivities(), new InMemoryExternalIds()]];
        yield 'PostgreSQL' => [static function (): array {
            $db = TestDatabase::emptied();

            return [new DbalActivities($db), new DbalExternalIds($db)];
        }];
    }

    /** @param Closure(): array{Activities, ExternalIds} $make */
    #[DataProvider('stores')]
    public function testKeepsOneIdPerTargetAndActivity(Closure $make): void
    {
        [$activities, $ids] = $make();
        $a = TestActivity::fromGarmin('1', '2026-12-10T08:00:00Z', 'A');
        $b = TestActivity::fromGarmin('2', '2026-12-10T09:00:00Z', 'B');
        $activities->add($a);
        $activities->add($b);

        self::assertSame([], $ids->of($a->id));
        $ids->remember($a->id, ExternalIds::STRAVA, '111');
        $ids->remember($a->id, ExternalIds::RIDEWITHGPS, '22');
        $ids->remember($a->id, ExternalIds::STRAVA, '333');
        $ids->remember($b->id, ExternalIds::STRAVA, '444');

        $of = $ids->of($a->id);
        ksort($of);
        self::assertSame(['ridewithgps' => '22', 'strava' => '333'], $of);
        self::assertSame(['strava' => '444'], $ids->of($b->id));
    }

    /** @param Closure(): array{Activities, ExternalIds} $make */
    #[DataProvider('stores')]
    public function testListsTheIdsOnATargetAndForgetsOne(Closure $make): void
    {
        [$activities, $ids] = $make();
        $a = TestActivity::fromGarmin('1', '2026-12-10T08:00:00Z', 'A');
        $b = TestActivity::fromGarmin('2', '2026-12-10T09:00:00Z', 'B');
        $activities->add($a);
        $activities->add($b);
        $ids->remember($a->id, ExternalIds::RIDEWITHGPS, '22');
        $ids->remember($b->id, ExternalIds::RIDEWITHGPS, '23');
        $ids->remember($a->id, ExternalIds::STRAVA, '111');

        $onTarget = $ids->onTarget(ExternalIds::RIDEWITHGPS);
        ksort($onTarget);
        $expected = [$a->id->asString() => '22', $b->id->asString() => '23'];
        ksort($expected);
        self::assertSame($expected, $onTarget);

        $ids->forget($a->id, ExternalIds::RIDEWITHGPS);

        self::assertSame([$b->id->asString() => '23'], $ids->onTarget(ExternalIds::RIDEWITHGPS));
        self::assertSame(['strava' => '111'], $ids->of($a->id));
    }
}
