<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\RenewSiteRoutes\RenewSiteRoutes;
use App\Application\ShowSiteRoutes\ShowSiteRoutes;
use App\Domain\EncodedLine;
use App\Domain\Route;
use App\Domain\SiteLines;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\DbalActivityEnds;
use App\Infrastructure\DbalSiteActivities;
use App\Infrastructure\DbalSiteRoutes;
use App\Infrastructure\DbalTransaction;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** What only PostgreSQL can show: the change is whole or not at all, and two at once wait for each other. */
final class SiteRoutesTransactionTest extends TestCase
{
    private Connection $db;
    private DbalSiteRoutes $routes;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->db = TestDatabase::emptied();
        $this->routes = new DbalSiteRoutes($this->db);
        $this->now = new DateTimeImmutable('2026-12-14T12:00:00Z');
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Lantern Way');
        new DbalActivities($this->db)->add($activity);
        $route = new Route([EncodedLine::of([[10.0, 20.0], [10.01, 20.0]])]);
        new DbalActivityEnds($this->db)->record($activity->id, null, $route, $activity->startedAt);
    }

    public function testTheSwitchMakesAndDeletesTheStoredLines(): void
    {
        $show = new ShowSiteRoutes($this->routes, $this->renew(), new DbalTransaction($this->db));

        $show->run(true, $this->now);
        self::assertSame(
            [EncodedLine::of([[10.0, 20.0], [10.01, 20.0]], SiteLines::DECIMALS)],
            $this->routes->lines(),
        );

        $show->run(false, $this->now);
        self::assertSame(
            ['is_shown' => false, 'lines' => null, 'route_count' => 0, 'renewed_at' => null],
            $this->db->fetchAssociative('SELECT is_shown, lines, route_count, renewed_at FROM site_routes'),
        );
    }

    public function testWhatFailsLeavesThemAsTheyWere(): void
    {
        $this->routes->show();
        $this->renew()->run($this->now);
        $before = $this->routes->lines();

        try {
            new DbalTransaction($this->db)->run(function (): void {
                $this->routes->hide();
                throw new RuntimeException('the database went away');
            });
        } catch (RuntimeException) {
        }

        self::assertSame($before, $this->routes->lines());
    }

    public function testTheTableHoldsNoLinesWhileTheyAreNotShown(): void
    {
        $this->expectException(DriverException::class);
        $this->db->executeStatement("UPDATE site_routes SET lines = '[]'");
    }

    public function testAnotherChangeWaitsUntilThisOneIsDone(): void
    {
        $other = TestDatabase::another();
        $other->executeStatement("SET lock_timeout = '100ms'");
        $this->db->beginTransaction();
        $this->routes->lock();
        try {
            new DbalSiteRoutes($other)->lock();
            self::fail('The other one did not wait.');
        } catch (DriverException $e) {
            self::assertStringContainsString('lock timeout', $e->getMessage());
        } finally {
            $this->db->rollBack();
        }

        self::assertFalse(new DbalSiteRoutes($other)->lock());
        $other->close();
    }

    private function renew(): RenewSiteRoutes
    {
        return new RenewSiteRoutes(
            $this->routes,
            new DbalSiteActivities($this->db),
            new DbalTransaction($this->db),
        );
    }
}
