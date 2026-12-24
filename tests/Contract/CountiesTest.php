<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Counties;
use App\Domain\County;
use App\Infrastructure\DbalCounties;
use App\Infrastructure\InMemoryCounties;
use App\Tests\TestDatabase;
use App\Tests\TestTown;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The counties: the same from PostgreSQL and from memory. */
final class CountiesTest extends TestCase
{
    /** @return iterable<string, array{Closure(): Counties}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): Counties => new InMemoryCounties()];
        yield 'PostgreSQL' => [static fn (): Counties => new DbalCounties(TestDatabase::emptied())];
    }

    /** @param Closure(): Counties $make */
    #[DataProvider('stores')]
    public function testKeepsWhatTheMapHasNow(Closure $make): void
    {
        $counties = $make();
        self::assertNull($counties->refreshedAt('HU'));
        self::assertSame([], $counties->of('HU'));

        [$a, $b, $c] = [self::county('1', 'A'), self::county('2', 'B'), self::county('3', 'C')];
        $counties->refresh('HU', [$b, $a], new DateTimeImmutable('2026-12-01T10:00:00Z'));
        $counties->refresh('AT', [$c], new DateTimeImmutable('2026-12-01T10:00:00Z'));
        self::assertEquals([$a, $b], $counties->of('HU'));

        $counties->refresh('HU', [$b], $later = new DateTimeImmutable('2026-12-02T10:00:00Z'));
        self::assertEquals([$b], $counties->of('HU'));
        self::assertEquals([$c], $counties->of('AT'));
        self::assertEquals($later, $counties->refreshedAt('HU'));
    }

    private static function county(string $id, string $name): County
    {
        return County::fromTrusted('relation/' . $id, $name, TestTown::of($name, 47.0, 48.0, 18.0, 20.0)->shape);
    }
}
