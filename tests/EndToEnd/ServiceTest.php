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
        $query = '{ activities { totalCount nodes { name track { points { time } } } } garminConnection { keySet } }';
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
                'garminConnection' => ['keySet' => false],
            ]],
            json_decode((string) $response->getContent(), true),
        );
        $kernel->shutdown();
    }

    public function testTheSyncCommandSaysTheKeyIsMissing(): void
    {
        TestDatabase::emptied();
        $kernel = new Kernel('test', false);
        $sync = new CommandTester(new Application($kernel)->find('activities:sync'));

        self::assertSame(1, $sync->execute([]));
        self::assertStringContainsString('No Garmin Personal API key is set.', $sync->getDisplay());
        $kernel->shutdown();
    }
}
