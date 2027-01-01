<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Kernel;
use App\Tests\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;

use function Safe\json_decode;
use function Safe\json_encode;

/**
 * The booted application with its real configuration (environment `test`: PostgreSQL, the
 * Flysystem local folder, the Garmin client): the container's definitions hold together. One
 * request per way in, on purpose.
 */
final class ServiceTest extends TestCase
{
    public function testAnswersGraphQLFromPostgreSQL(): void
    {
        $db = TestDatabase::emptied();
        $db->executeStatement(<<<'SQL'
            INSERT INTO activities (id, source, garmin_id, sport, started_at, duration_seconds,
                distance_meters, elevation_gain_meters, name, description, garmin_name, garmin_description,
                file_path, created_at, updated_at)
            VALUES ('01a26975-4fbd-754c-92e2-b9c344f9c8bd', 'garmin', '7', 'cycling', '2026-12-01 08:00:00+00',
                3600, 20000, 150, 'Ride', '', 'Ride', NULL, NULL, now(), now())
            SQL);
        $kernel = new Kernel('test', false);
        $query = '{ activities { totalCount nodes { name track { points { time } } } } garminStatus { keySet } }';
        $response = $kernel->handle(Request::create(
            '/graphql/admin',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['query' => $query]),
        ));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            ['data' => [
                'activities' => ['totalCount' => 1, 'nodes' => [['name' => 'Ride', 'track' => null]]],
                'garminStatus' => ['keySet' => false],
            ]],
            json_decode((string) $response->getContent(), true),
        );
        $kernel->shutdown();
    }

    public function testTheEventOfAChangeNamesWhoDidIt(): void
    {
        $db = TestDatabase::emptied();
        $db->executeStatement(<<<'SQL'
            INSERT INTO activities (id, source, garmin_id, sport, started_at, duration_seconds,
                distance_meters, elevation_gain_meters, name, description, garmin_name, garmin_description,
                file_path, created_at, updated_at)
            VALUES ('01a26975-4fbd-754c-92e2-b9c344f9c8bd', 'garmin', '7', 'cycling', '2026-12-01 08:00:00+00',
                3600, 20000, 150, 'Ride', '', 'Ride', NULL, NULL, now(), now())
            SQL);
        $kernel = new Kernel('test', false);
        foreach (['admin-app' => 'One', 'claude' => 'Two', '' => 'Three'] as $client => $name) {
            $request = Request::create(
                '/graphql/admin',
                'POST',
                server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_CLIENT' => $client],
                content: json_encode(['query' => 'mutation { renameActivity(input: { '
                    . "id: \"01a26975-4fbd-754c-92e2-b9c344f9c8bd\", name: \"$name\" }) { activity { name } } }"]),
            );
            $kernel->terminate($request, $kernel->handle($request));
        }

        self::assertSame(['owner', 'claude', null], $db->fetchFirstColumn(<<<'SQL'
            SELECT body::jsonb->>'actor' FROM messenger_messages
            WHERE queue_name = 'outbox' AND body::jsonb->>'type' = 'activities.activity.renamed' ORDER BY id
            SQL));
        $kernel->shutdown();
    }

    public function testTellsHowLongTheOldestNameChangeHasWaited(): void
    {
        $db = TestDatabase::emptied();
        $kernel = new Kernel('test', false);
        self::assertStringContainsString("activities_title_pushes_oldest_hours 0\n", $this->metrics($kernel));

        $db->executeStatement(<<<'SQL'
            INSERT INTO activities (id, source, garmin_id, sport, started_at, duration_seconds,
                distance_meters, elevation_gain_meters, name, description, garmin_name, garmin_description,
                file_path, created_at, updated_at)
            VALUES ('01a26975-4fbd-754c-92e2-b9c344f9c8bd', 'garmin', '7', 'cycling', '2026-12-01 08:00:00+00',
                3600, 20000, 150, 'Ride', '', 'Ride', NULL, NULL, now(), now())
            SQL);
        $db->executeStatement(<<<'SQL'
            INSERT INTO title_pushes (activity_id, target, attempts, next_attempt_at, last_error, owed_at)
            VALUES ('01a26975-4fbd-754c-92e2-b9c344f9c8bd', 'strava', 3, NULL, 'failed', now() - interval '30 hours'),
                ('01a26975-4fbd-754c-92e2-b9c344f9c8bd', 'ridewithgps', 0, NULL, NULL, now())
            SQL);

        self::assertMatchesRegularExpression(
            '/^activities_title_pushes_oldest_hours 30(\.0\d*)?$/m',
            $this->metrics($kernel),
        );
        $kernel->shutdown();
    }

    public function testCountsPerTargetTheActivitiesOverADayOldItTakesWithoutALink(): void
    {
        $db = TestDatabase::emptied();
        $db->executeStatement(<<<'SQL'
            INSERT INTO activities (id, source, garmin_id, sport, started_at, duration_seconds,
                distance_meters, elevation_gain_meters, name, description, garmin_name, garmin_description,
                file_path, created_at, updated_at)
            VALUES
                ('01a26975-4fbd-754c-92e2-b9c344f9c801', 'garmin', '1', 'cycling', '2026-12-01 08:00:00+00',
                    3600, 20000, 150, 'Linked', '', 'Linked', NULL, NULL, now(), now()),
                ('01a26975-4fbd-754c-92e2-b9c344f9c802', 'garmin', '2', 'cycling', '2026-12-02 08:00:00+00',
                    3600, 20000, 150, 'Unlinked', '', 'Unlinked', NULL, NULL, now(), now()),
                ('01a26975-4fbd-754c-92e2-b9c344f9c803', 'garmin', '3', 'virtual_ride', '2026-12-03 08:00:00+00',
                    3600, 20000, 150, 'Indoor', '', 'Indoor', NULL, NULL, now(), now()),
                ('01a26975-4fbd-754c-92e2-b9c344f9c804', 'garmin', '4', 'cycling', now() - interval '1 hour',
                    3600, 20000, 150, 'Just now', '', 'Just now', NULL, NULL, now(), now())
            SQL);
        $db->executeStatement(<<<'SQL'
            INSERT INTO external_ids (activity_id, target, external_id)
            VALUES ('01a26975-4fbd-754c-92e2-b9c344f9c801', 'strava', '555'),
                ('01a26975-4fbd-754c-92e2-b9c344f9c801', 'ridewithgps', '77')
            SQL);
        $kernel = new Kernel('test', false);

        $metrics = $this->metrics($kernel);

        // Not the recent one; the virtual ride only on Strava (Ride with GPS does not take it).
        self::assertStringContainsString('activities_unlinked{target="ridewithgps"} 1' . "\n", $metrics);
        self::assertStringContainsString('activities_unlinked{target="strava"} 2' . "\n", $metrics);
        $kernel->shutdown();
    }

    public function testShowsTheRoutesOnTheSiteToAnyone(): void
    {
        $db = TestDatabase::emptied();
        $db->executeStatement(<<<'SQL'
            INSERT INTO activities (id, source, garmin_id, sport, started_at, duration_seconds,
                distance_meters, elevation_gain_meters, name, description, garmin_name, garmin_description,
                file_path, created_at, updated_at)
            VALUES ('01a26975-4fbd-754c-92e2-b9c344f9c8bd', 'garmin', '7', 'hiking', '2026-12-01 08:00:00+00',
                3600, 20000, 150, 'Lantern Way', '', 'Lantern Way', NULL, 'activities/2026/7.fit', now(), now())
            SQL);
        // from 10, 20 to 10.01, 20
        $db->executeStatement(<<<'SQL'
            INSERT INTO activity_ends (activity_id, route, ended_at)
            VALUES ('01a26975-4fbd-754c-92e2-b9c344f9c8bd', '["_c`|@_gayBo}@?"]', '2026-12-01 09:00:00+00')
            SQL);
        $kernel = new Kernel('test', false);
        $public = '{ publicRoutes { lines } }';
        self::assertSame(['publicRoutes' => null], $this->ask($kernel, 'public', $public));
        self::assertStringContainsString("activities_site_routes_bytes 0\n", $this->metrics($kernel));

        $this->ask($kernel, 'admin', 'mutation { showSiteRoutes(isShown: true) { siteRoutes { isShown } } }');
        self::assertSame(['publicRoutes' => ['lines' => ['_ibE_seKgE?']]], $this->ask($kernel, 'public', $public));
        self::assertStringContainsString("activities_site_routes_bytes 15\n", $this->metrics($kernel));

        $this->ask($kernel, 'admin', 'mutation { keepActivityOffSite(id: "01a26975-4fbd-754c-92e2-b9c344f9c8bd")'
            . ' { activity { isOffSite } } }');
        self::assertSame(['publicRoutes' => ['lines' => []]], $this->ask($kernel, 'public', $public));
        $kernel->shutdown();
    }

    public function testTheSyncCommandSaysWhyItCannotRunWithoutTheKey(): void
    {
        TestDatabase::emptied();
        $kernel = new Kernel('test', false);
        $sync = new CommandTester(new Application($kernel)->find('activities:sync'));

        self::assertSame(1, $sync->execute([]));
        // no connections service here: the key cannot be read, and the sync says so instead of failing
        self::assertStringContainsString('The Garmin key could not be read now', $sync->getDisplay());
        $kernel->shutdown();
    }

    /** @return mixed the answer's data */
    private function ask(Kernel $kernel, string $variant, string $query): mixed
    {
        $response = $kernel->handle(Request::create(
            '/graphql/' . $variant,
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['query' => $query]),
        ));
        $body = json_decode((string) $response->getContent(), true);
        self::assertIsArray($body);
        self::assertArrayNotHasKey('errors', $body, json_encode($body['errors'] ?? null));

        return $body['data'] ?? null;
    }

    private function metrics(Kernel $kernel): string
    {
        $response = $kernel->handle(Request::create('/metrics'));
        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getContent();
    }
}
