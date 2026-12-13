<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\Jobs\ImportRequested;
use App\Application\Jobs\SyncRequested;
use App\Domain\ActivityFiles;
use App\Domain\ExternalIds;
use App\Infrastructure\InMemoryActivities;
use App\Kernel;
use App\Tests\Fakes\StravaTarget;
use App\Tests\TestActivity;
use App\Tests\TestContainer;
use App\Tests\TestFit;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

use function Safe\json_decode;
use function Safe\json_encode;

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

        $first = $this->query(
            '{ activities(first: 2) { nodes { name source garminId startedAt }'
            . ' pageInfo { hasNextPage endCursor } totalCount } }',
        );
        self::assertSame([
            [
                'name' => 'Ride 3',
                'source' => 'GARMIN',
                'garminId' => '3',
                'startedAt' => '2026-12-03T08:00:00.000+00:00',
            ],
            [
                'name' => 'Ride 2',
                'source' => 'GARMIN',
                'garminId' => '2',
                'startedAt' => '2026-12-02T08:00:00.000+00:00',
            ],
        ], self::at($first, 'data', 'activities', 'nodes'));
        self::assertTrue(self::at($first, 'data', 'activities', 'pageInfo', 'hasNextPage'));
        self::assertSame(3, self::at($first, 'data', 'activities', 'totalCount'));

        $next = $this->query(
            'query ($after: String) {'
            . ' activities(first: 2, after: $after) { nodes { name } pageInfo { hasNextPage } } }',
            ['after' => self::at($first, 'data', 'activities', 'pageInfo', 'endCursor')],
        );
        self::assertSame([['name' => 'Ride 1']], self::at($next, 'data', 'activities', 'nodes'));
        self::assertFalse(self::at($next, 'data', 'activities', 'pageInfo', 'hasNextPage'));
    }

    public function testRenamesAndAnswersRefusalsAsUserErrors(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $rename = 'mutation ($input: RenameActivityInput!) { renameActivity(input: $input) {'
            . ' activity { name description pendingTitlePushes { target attempts } }'
            . ' userErrors { path code message } } }';

        $renamed = $this->query(
            $rename,
            ['input' => ['id' => $activity->id->asString(), 'name' => 'Coffee ride', 'description' => 'Flat white']],
        );
        self::assertSame('Coffee ride', self::at($renamed, 'data', 'renameActivity', 'activity', 'name'));
        self::assertSame('Flat white', self::at($renamed, 'data', 'renameActivity', 'activity', 'description'));
        self::assertSame(
            [['target' => 'strava', 'attempts' => 0], ['target' => 'ridewithgps', 'attempts' => 0]],
            self::at($renamed, 'data', 'renameActivity', 'activity', 'pendingTitlePushes'),
        );
        self::assertSame([], self::at($renamed, 'data', 'renameActivity', 'userErrors'));

        $empty = $this->query($rename, ['input' => ['id' => $activity->id->asString(), 'name' => '  ']]);
        self::assertSame(
            [['path' => ['input', 'name'], 'code' => 'REQUIRED', 'message' => 'The name is empty.']],
            self::at($empty, 'data', 'renameActivity', 'userErrors'),
        );
        $missing = $this->query($rename, ['input' => ['id' => 'nope', 'name' => 'X']]);
        self::assertSame('NOT_FOUND', self::at($missing, 'data', 'renameActivity', 'userErrors', 0, 'code'));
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

        $answer = $this->query(
            'query ($id: ID!) {'
            . ' activity(id: $id) { track(maxPoints: 2) { points { time latitude heartRate power } } } }',
            ['id' => $activity->id->asString()],
        );
        self::assertSame([
            ['time' => '2026-12-01T08:00:00.000+00:00', 'latitude' => 47.5, 'heartRate' => 90, 'power' => null],
            ['time' => '2026-12-01T08:00:02.000+00:00', 'latitude' => 47.7, 'heartRate' => 92, 'power' => null],
        ], self::at($answer, 'data', 'activity', 'track', 'points'));
    }

    public function testHandsLongWorkToTheWorker(): void
    {
        $started = $this->query('mutation { syncActivities { started userErrors { code } } }');
        self::assertSame(['started' => true, 'userErrors' => []], self::at($started, 'data', 'syncActivities'));
        self::assertInstanceOf(SyncRequested::class, $this->lastJob());

        $this->query('mutation { importStravaExport(path: "uploads/export.zip") { started } }');
        $import = $this->lastJob();
        self::assertInstanceOf(ImportRequested::class, $import);
        self::assertSame('uploads/export.zip', $import->path);
    }

    /**
     * The job the last request queued (the kernel empties the in-memory queue between requests).
     *
     * @phpstan-impure
     */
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
        $answer = $this->query(
            'mutation { setGarminKey(input: { key: "the-key", expiresAt: "2027-12-12T00:00:00Z" }) {'
            . ' garminStatus { keySet keyExpiresAt lastSyncAt } userErrors { code } } }',
        );
        self::assertSame(
            ['keySet' => true, 'keyExpiresAt' => '2027-12-12T00:00:00.000+00:00', 'lastSyncAt' => null],
            self::at($answer, 'data', 'setGarminKey', 'garminStatus'),
        );
        $refused = $this->query('mutation { setGarminKey(input: { key: "has spaces" }) { userErrors { path code } } }');
        self::assertSame(
            [['path' => ['input', 'key'], 'code' => 'INVALID_KEY']],
            self::at($refused, 'data', 'setGarminKey', 'userErrors'),
        );
    }

    public function testTotalsTakeTheGroupFromTheEnum(): void
    {
        $this->activities()->add(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride', meters: 1234.5));
        $answer = $this->query('{ activityTotals(groupBy: YEAR, sport: "cycling") { key count distanceMeters } }');
        self::assertSame(
            [['key' => '2026', 'count' => 1, 'distanceMeters' => 1234.5]],
            self::at($answer, 'data', 'activityTotals'),
        );
    }

    public function testAnActivityIsAFederationEntity(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $answer = $this->query(
            'query ($r: [_Any!]!) { _entities(representations: $r) { ... on Activity { name } } }',
            ['r' => [['__typename' => 'Activity', 'id' => $activity->id->asString()]]],
        );
        self::assertSame([['name' => 'Ride']], self::at($answer, 'data', '_entities'));
    }

    public function testTitleTargetsCanBeConnectedAndDisconnected(): void
    {
        $strava = $this->container->get(StravaTarget::class);
        self::assertInstanceOf(StravaTarget::class, $strava);
        $strava->connected = false;

        self::assertSame(
            [
                ['name' => 'strava', 'configured' => true, 'connected' => false],
                ['name' => 'ridewithgps', 'configured' => true, 'connected' => true],
            ],
            self::at($this->query('{ titleTargets { name configured connected } }'), 'data', 'titleTargets'),
        );
        self::assertSame(
            'https://strava.test/authorize?redirect_uri=https%3A%2F%2Fadmin.test%2Fcb&state=s1',
            self::at($this->query(
                '{ titleTargetAuthorizeUrl(target: "strava", redirectUri: "https://admin.test/cb", state: "s1") }',
            ), 'data', 'titleTargetAuthorizeUrl'),
        );

        $connected = $this->query(
            'mutation { connectTitleTarget(input: {target: "strava", code: "c1", redirectUri: "https://admin.test/cb"})'
            . ' '
            . '{ titleTarget { name connected } userErrors { path code } } }',
        );
        self::assertSame(
            ['titleTarget' => ['name' => 'strava', 'connected' => true], 'userErrors' => []],
            self::at($connected, 'data', 'connectTitleTarget'),
        );
        self::assertSame(['c1'], $strava->codes);

        $disconnected = $this->query(
            'mutation { disconnectTitleTarget(target: "strava") { titleTarget { connected } userErrors { code } } }',
        );
        self::assertSame(
            ['titleTarget' => ['connected' => false], 'userErrors' => []],
            self::at($disconnected, 'data', 'disconnectTitleTarget'),
        );
    }

    public function testARefusedOrUnknownConnectionIsAUserError(): void
    {
        $refused = $this->query(
            'mutation { connectTitleTarget(input: {target: "ridewithgps", code: "refused", redirectUri: "x"}) '
            . '{ titleTarget { name } userErrors { path code message } } }',
        );
        self::assertSame(['titleTarget' => null, 'userErrors' => [[
            'path' => ['input', 'code'],
            'code' => 'CONNECT_FAILED',
            'message' => 'The target refused the code.',
        ]]], self::at($refused, 'data', 'connectTitleTarget'));

        $unknown = $this->query('mutation { disconnectTitleTarget(target: "garmin") { userErrors { path code } } }');
        self::assertSame(
            [['path' => ['target'], 'code' => 'UNKNOWN_TARGET']],
            self::at($unknown, 'data', 'disconnectTitleTarget', 'userErrors'),
        );
    }

    public function testLinksToTheActivityWhereTheHubKnowsIt(): void
    {
        $activity = TestActivity::fromGarmin('123', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $externalIds = $this->container->get(ExternalIds::class);
        self::assertInstanceOf(ExternalIds::class, $externalIds);
        $externalIds->remember($activity->id, ExternalIds::STRAVA, '456');

        self::assertSame(
            [
                'garmin' => 'https://connect.garmin.com/modern/activity/123',
                'strava' => 'https://www.strava.com/activities/456',
                'ridewithgps' => null,
            ],
            self::at(
                $this->query(
                    'query ($id: ID!) { activity(id: $id) { links { garmin strava ridewithgps } } }',
                    ['id' => $activity->id->asString()],
                ),
                'data',
                'activity',
                'links',
            ),
        );
    }

    public function testAnActivityKeptOnALocalFolderHasNoFilesFile(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);

        self::assertNull(self::at(
            $this->query('query ($id: ID!) { activity(id: $id) { file { id } } }', ['id' => $activity->id->asString()]),
            'data',
            'activity',
            'file',
        ));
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
     * @return array<mixed>
     */
    private function query(string $query, array $variables = []): array
    {
        $response = $this->kernel->handle(Request::create(
            '/graphql/admin',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['query' => $query, 'variables' => $variables]),
        ));
        $body = json_decode((string) $response->getContent(), true);
        self::assertIsArray($body);
        self::assertArrayNotHasKey('errors', $body, json_encode($body['errors'] ?? null));

        return $body;
    }

    /** The value at the path in an answer, each step checked to be there. */
    private static function at(mixed $value, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }
}
