<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\SiteLines;
use App\Domain\SiteRoutes;
use App\Domain\SiteRoutesStatus;
use App\Infrastructure\DbalSiteRoutes;
use App\Infrastructure\InMemorySiteRoutes;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The routes on the owner's site and their switch: the same from PostgreSQL and from memory. */
final class SiteRoutesTest extends TestCase
{
    /** @return iterable<string, array{Closure(): SiteRoutes}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): SiteRoutes => new InMemorySiteRoutes()];
        yield 'PostgreSQL' => [static fn (): SiteRoutes => new DbalSiteRoutes(TestDatabase::emptied())];
    }

    /** @param Closure(): SiteRoutes $make */
    #[DataProvider('stores')]
    public function testAreOffAtFirstAndTakeNoLinesThen(Closure $make): void
    {
        $routes = $make();

        self::assertFalse($routes->lock());
        self::assertFalse($routes->write(new SiteLines(['abc'], 1), self::at('02:30')));
        self::assertNull($routes->lines());
        self::assertEquals(new SiteRoutesStatus(false, 0, null), $routes->status());
    }

    /** @param Closure(): SiteRoutes $make */
    #[DataProvider('stores')]
    public function testKeepWhatWasWrittenUntilTheyAreHidden(Closure $make): void
    {
        $routes = $make();
        $routes->show();
        self::assertTrue($routes->lock());

        // characters of the encoding that JSON writes in another way
        $lines = ['\\{}`~', '_p~iF~ps|U', '"/?@'];
        self::assertTrue($routes->write(new SiteLines($lines, 2), self::at('02:30')));
        self::assertSame($lines, $routes->lines());
        self::assertEquals(new SiteRoutesStatus(true, 2, self::at('02:30')), $routes->status());

        // shown already: nothing is lost
        $routes->show();
        self::assertSame($lines, $routes->lines());

        $routes->hide();
        self::assertFalse($routes->lock());
        self::assertNull($routes->lines());
        self::assertEquals(new SiteRoutesStatus(false, 0, null), $routes->status());
    }

    /** @param Closure(): SiteRoutes $make */
    #[DataProvider('stores')]
    public function testAreWrittenOnlyWhenTheyAreOthers(Closure $make): void
    {
        $routes = $make();
        $routes->show();
        self::assertSame([], $routes->lines());

        self::assertTrue($routes->write(new SiteLines([], 0), self::at('01:00')), 'the first ones');
        self::assertFalse($routes->write(new SiteLines([], 0), self::at('02:00')));
        self::assertTrue($routes->write(new SiteLines(['a', 'b'], 2), self::at('03:00')));
        self::assertFalse($routes->write(new SiteLines(['a', 'b'], 2), self::at('04:00')));
        self::assertEquals(self::at('03:00'), $routes->status()->renewedAt);
        self::assertTrue($routes->write(new SiteLines(['a', 'b'], 1), self::at('05:00')));
        self::assertTrue($routes->write(new SiteLines(['a', 'c'], 1), self::at('06:00')));
        self::assertEquals(new SiteRoutesStatus(true, 1, self::at('06:00')), $routes->status());
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-02T$time:00Z");
    }
}
