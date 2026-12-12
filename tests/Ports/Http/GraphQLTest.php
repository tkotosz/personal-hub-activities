<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\Jobs\ImportRequested;
use App\Application\Jobs\SyncRequested;
use App\Infrastructure\InMemoryActivities;
use App\Kernel;
use App\Tests\TestActivity;
use App\Tests\TestContainer;
use App\Tests\TestFit;
use App\Domain\ActivityFiles;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The GraphQL way in: arguments read into the use cases' commands, results and errors answered in
 * the schema's shape. On the app's container with the in-memory adapters (the rules themselves are
 * the application tests').
 */
final class GraphQLTest extends TestCase
{
    private Kernel $kernel;
    private ContainerInterface $container;

    protected function setUp(): void
    {
        $this->kernel = TestContainer::kernel();
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $this->container = $container;
    }

    public function testListsActivitiesAPageAtATime(): void
    {
        foreach (['1' => '2026-12-01', '2' => '2026-12-02', '3' => '2026-12-03'] as $id => $day) {
            $this->activities()->add(TestActivity::fromGarmin((string) $id, $day . 'T08:00:00Z', 'Ride ' . $id));
        }

        $first = $this->query('{ activities(first: 2) { nodes { name source garminId startedAt } pageInfo { hasNextPage endCursor } totalCount } }');
        self::assertSame([
            ['name' => 'Ride 3', 'source' => 'GARMIN', 'garminId' => '3', 'startedAt' => '2026-12-03T08:00:00.000+00:00'],
            ['name' => 'Ride 2', 'source' => 'GARMIN', 'garminId' => '2', 'startedAt' => '2026-12-02T08:00:00.000+00:00'],
        ], $first['data']['activities']['nodes']);
        self::assertTrue($first['data']['activities']['pageInfo']['hasNextPage']);
        self::assertSame(3, $first['data']['activities']['totalCount']);

        $next = $this->query(
            'query ($after: String) { activities(first: 2, after: $after) { nodes { name } pageInfo { hasNextPage } } }',
            ['after' => $first['data']['activities']['pageInfo']['endCursor']],
        );
        self::assertSame([['name' => 'Ride 1']], $next['data']['activities']['nodes']);
        self::assertFalse($next['data']['activities']['pageInfo']['hasNextPage']);
    }

    public function testRenamesAndAnswersRefusalsAsUserErrors(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $rename = 'mutation ($input: RenameActivityInput!) { renameActivity(input: $input) { activity { name description pendingTitlePushes { target attempts } } userErrors { path code message } } }';

        $renamed = $this->query($rename, ['input' => ['id' => $activity->id->asString(), 'name' => 'Coffee ride', 'description' => 'Flat white']]);
        self::assertSame('Coffee ride', $renamed['data']['renameActivity']['activity']['name']);
        self::assertSame('Flat white', $renamed['data']['renameActivity']['activity']['description']);
        self::assertSame([['target' => 'strava', 'attempts' => 0], ['target' => 'ridewithgps', 'attempts' => 0]], $renamed['data']['renameActivity']['activity']['pendingTitlePushes']);
        self::assertSame([], $renamed['data']['renameActivity']['userErrors']);

        $empty = $this->query($rename, ['input' => ['id' => $activity->id->asString(), 'name' => '  ']]);
        self::assertSame([['path' => ['input', 'name'], 'code' => 'REQUIRED', 'message' => 'The name is empty.']], $empty['data']['renameActivity']['userErrors']);
        $missing = $this->query($rename, ['input' => ['id' => 'nope', 'name' => 'X']]);
        self::assertSame('NOT_FOUND', $missing['data']['renameActivity']['userErrors'][0]['code']);
    }

    public function testGivesTheTrackFromTheFile(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $files = $this->container->get(ActivityFiles::class);
        self::assertInstanceOf(ActivityFiles::class, $files);
        $files->write((string) $activity->filePath, TestFit::of(2, '2026-12-01T08:00:00Z', 60, 100.0, 0, [
            ['time' => '2026-12-01T08:00:00Z', 'lat' => 47.5, 'lon' => 19.0, 'hr' => 90],
            ['time' => '2026-12-01T08:00:01Z', 'lat' => 47.6, 'lon' => 19.1, 'hr' => 91],
            ['time' => '2026-12-01T08:00:02Z', 'lat' => 47.7, 'lon' => 19.2, 'hr' => 92],
        ]));

        $answer = $this->query('query ($id: ID!) { activity(id: $id) { track(maxPoints: 2) { points { time latitude heartRate power } } } }', ['id' => $activity->id->asString()]);
        self::assertSame([
            ['time' => '2026-12-01T08:00:00.000+00:00', 'latitude' => 47.5, 'heartRate' => 90, 'power' => null],
            ['time' => '2026-12-01T08:00:02.000+00:00', 'latitude' => 47.7, 'heartRate' => 92, 'power' => null],
        ], $answer['data']['activity']['track']['points']);
    }

    public function testHandsLongWorkToTheWorker(): void
    {
        self::assertSame(['started' => true, 'userErrors' => []], $this->query('mutation { syncActivities { started userErrors { code } } }')['data']['syncActivities']);
        self::assertInstanceOf(SyncRequested::class, $this->lastJob());

        $this->query('mutation { importStravaExport(path: "uploads/export.zip") { started } }');
        $import = $this->lastJob();
        self::assertInstanceOf(ImportRequested::class, $import);
        self::assertSame('uploads/export.zip', $import->path);
    }

    /** The job the last request queued (the kernel empties the in-memory queue between requests). */
    private function lastJob(): object
    {
        $jobs = $this->container->get('messenger.transport.jobs');
        self::assertInstanceOf(InMemoryTransport::class, $jobs);
        $sent = $jobs->getSent();
        self::assertCount(1, $sent);

        return $sent[0]->getMessage();
    }

    public function testKeepsTheGarminKeyAndShowsTheConnection(): void
    {
        $answer = $this->query('mutation { setGarminKey(input: { key: "the-key", expiresAt: "2027-12-12T00:00:00Z" }) { garminConnection { keySet keyExpiresAt lastSyncAt } userErrors { code } } }');
        self::assertSame(['keySet' => true, 'keyExpiresAt' => '2027-12-12T00:00:00.000+00:00', 'lastSyncAt' => null], $answer['data']['setGarminKey']['garminConnection']);
        $refused = $this->query('mutation { setGarminKey(input: { key: "has spaces" }) { userErrors { path code } } }');
        self::assertSame([['path' => ['input', 'key'], 'code' => 'INVALID_KEY']], $refused['data']['setGarminKey']['userErrors']);
    }

    public function testTotalsTakeTheGroupFromTheEnum(): void
    {
        $this->activities()->add(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride', meters: 1234.5));
        $answer = $this->query('{ activityTotals(groupBy: YEAR, sport: "cycling") { key count distanceMeters } }');
        self::assertSame([['key' => '2026', 'count' => 1, 'distanceMeters' => 1234.5]], $answer['data']['activityTotals']);
    }

    public function testAnActivityIsAFederationEntity(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $answer = $this->query(
            'query ($r: [_Any!]!) { _entities(representations: $r) { ... on Activity { name } } }',
            ['r' => [['__typename' => 'Activity', 'id' => $activity->id->asString()]]],
        );
        self::assertSame([['name' => 'Ride']], $answer['data']['_entities']);
    }

    public function testRefusesABodyWithoutAQuery(): void
    {
        $response = $this->kernel->handle(Request::create('/graphql/admin', 'POST', content: '{}'));
        self::assertSame(400, $response->getStatusCode());
    }

    private function activities(): InMemoryActivities
    {
        $activities = $this->container->get(InMemoryActivities::class);
        self::assertInstanceOf(InMemoryActivities::class, $activities);

        return $activities;
    }

    /**
     * @param array<string, mixed> $variables
     * @return array<string, mixed>
     */
    private function query(string $query, array $variables = []): array
    {
        $response = $this->kernel->handle(Request::create('/graphql/admin', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode(['query' => $query, 'variables' => $variables])));
        $body = json_decode((string) $response->getContent(), true);
        self::assertIsArray($body);
        self::assertArrayNotHasKey('errors', $body, (string) json_encode($body['errors'] ?? null));

        return $body;
    }
}
