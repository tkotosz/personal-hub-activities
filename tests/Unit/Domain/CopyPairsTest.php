<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Activity;
use App\Domain\CopyPairs;
use App\Domain\ListedCopy;
use App\Tests\TestActivity;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CopyPairsTest extends TestCase
{
    public function testPairsWithinTheWindowClosestFirstEachUsedOnce(): void
    {
        $a = self::activity('1', '08:00:00');
        $b = self::activity('2', '08:12:00');
        $copies = [self::copy('77', '08:09:00'), self::copy('78', '08:01:00'), self::copy('79', '09:00:00')];

        self::assertSame([['1', '78'], ['2', '77']], self::ids(CopyPairs::closestFirst([$a, $b], $copies, 600)));
    }

    public function testTheWindowIsInclusive(): void
    {
        $a = self::activity('1', '08:00:00');

        self::assertCount(1, CopyPairs::closestFirst([$a], [self::copy('77', '08:10:00')], 600));
        self::assertCount(0, CopyPairs::closestFirst([$a], [self::copy('77', '08:10:01')], 600));
    }

    public function testATieGoesToTheEarlierActivityWhateverTheOrder(): void
    {
        $early = self::activity('1', '08:00:00');
        $late = self::activity('2', '08:04:00');
        $copy = self::copy('77', '08:02:00');

        self::assertSame([['1', '77']], self::ids(CopyPairs::closestFirst([$late, $early], [$copy], 600)));
        self::assertSame([['1', '77']], self::ids(CopyPairs::closestFirst([$early, $late], [$copy], 600)));
    }

    public function testNothingToPair(): void
    {
        self::assertSame([], CopyPairs::closestFirst([], [self::copy('77', '08:00:00')], 600));
        self::assertSame([], CopyPairs::closestFirst([self::activity('1', '08:00:00')], [], 600));
    }

    private static function activity(string $garminId, string $time): Activity
    {
        return TestActivity::fromGarmin($garminId, '2026-12-14T' . $time . 'Z', 'Ride ' . $garminId);
    }

    private static function copy(string $id, string $time): ListedCopy
    {
        return new ListedCopy($id, new DateTimeImmutable('2026-12-14T' . $time . 'Z'));
    }

    /**
     * @param list<array{Activity, ListedCopy}> $pairs
     * @return list<array{string, string}> Garmin id and copy id of each pair
     */
    private static function ids(array $pairs): array
    {
        return array_map(
            static fn (array $p): array => [(string) $p[0]->garminId?->asString(), $p[1]->externalId],
            $pairs,
        );
    }
}
