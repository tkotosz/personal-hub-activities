<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\Jobs\ImportRequested;
use App\Application\Jobs\PushTitlesRequested;
use App\Application\Jobs\SyncRequested;
use App\Domain\ActivityEnds;
use App\Domain\ActivityFiles;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use App\Domain\Area;
use App\Domain\ExternalIds;
use App\Domain\PeakKind;
use App\Domain\Peaks;
use App\Domain\Position;
use App\Domain\Route;
use App\Domain\Sky;
use App\Domain\SummitVisit;
use App\Domain\SummitVisits;
use App\Domain\Towns;
use App\Domain\TownVisit;
use App\Domain\TownVisits;
use App\Domain\TrackEnds;
use App\Infrastructure\InMemoryActivities;
use App\Kernel;
use App\Tests\Fakes\FakeGarminKey;
use App\Tests\Fakes\StravaTarget;
use App\Tests\TestActivity;
use App\Tests\TestContainer;
use App\Tests\TestFit;
use App\Tests\TestPeak;
use App\Tests\TestTown;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Envelope;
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

        self::assertInstanceOf(PushTitlesRequested::class, $this->lastJob(), 'the name is sent at once');

        $empty = $this->query($rename, ['input' => ['id' => $activity->id->asString(), 'name' => '  ']]);
        self::assertSame(
            [['path' => ['input', 'name'], 'code' => 'REQUIRED', 'message' => 'The name is empty.']],
            self::at($empty, 'data', 'renameActivity', 'userErrors'),
        );
        self::assertSame([], $this->jobs());
        $missing = $this->query($rename, ['input' => ['id' => 'nope', 'name' => 'X']]);
        self::assertSame('NOT_FOUND', self::at($missing, 'data', 'renameActivity', 'userErrors', 0, 'code'));
    }

    public function testSendsANameAgain(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $resend = 'mutation ($id: ID!) { resendActivityName(id: $id) {'
            . ' activity { name pendingTitlePushes { target } } userErrors { path code } } }';

        $sent = $this->query($resend, ['id' => $activity->id->asString()]);
        self::assertSame(
            [
                'activity' => [
                    'name' => 'Ride',
                    'pendingTitlePushes' => [['target' => 'strava'], ['target' => 'ridewithgps']],
                ],
                'userErrors' => [],
            ],
            self::at($sent, 'data', 'resendActivityName'),
        );
        self::assertInstanceOf(PushTitlesRequested::class, $this->lastJob());

        self::assertSame(
            ['activity' => null, 'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']]],
            self::at($this->query($resend, ['id' => 'nope']), 'data', 'resendActivityName'),
        );
        self::assertSame([], $this->jobs());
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

    public function testShowsTheSummits(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Hike');
        $this->activities()->add($activity);
        $peaks = $this->container->get(Peaks::class);
        $visits = $this->container->get(SummitVisits::class);
        self::assertInstanceOf(Peaks::class, $peaks);
        self::assertInstanceOf(SummitVisits::class, $visits);
        $peak = TestPeak::of('Kettle Hill', 47.5, 19.0, 437, 'node/1', PeakKind::Pass);
        $at = new DateTimeImmutable('2026-12-01T09:00:00Z');
        $peaks->refresh('HU', [$peak], $at);
        $visits->record($activity->id, new Area(47.4, 47.6, 18.9, 19.1), [new SummitVisit($peak, $at, 12.5)], $at);

        $answer = $this->query('{ summits { id kind name elevationMeters latitude longitude visitCount firstVisitAt'
            . ' lastVisitAt visits { activity { name } distanceMeters isFirst } }'
            . ' summitsStatus { countries { country peaks refreshedAt } activitiesWithoutPeaksAround { name } }'
            . ' activities { nodes { summits { summit { name } reachedAt distanceMeters isFirst } } } }');

        $time = '2026-12-01T09:00:00.000+00:00';
        self::assertSame([[
            'id' => 'node/1',
            'kind' => 'PASS',
            'name' => 'Kettle Hill',
            'elevationMeters' => 437,
            'latitude' => 47.5,
            'longitude' => 19,
            'visitCount' => 1,
            'firstVisitAt' => $time,
            'lastVisitAt' => $time,
            'visits' => [['activity' => ['name' => 'Hike'], 'distanceMeters' => 12.5, 'isFirst' => true]],
        ]], self::at($answer, 'data', 'summits'));
        self::assertSame(
            [
                'countries' => [['country' => 'HU', 'peaks' => 1, 'refreshedAt' => $time]],
                'activitiesWithoutPeaksAround' => [],
            ],
            self::at($answer, 'data', 'summitsStatus'),
        );
        self::assertSame(
            [[
                'summit' => ['name' => 'Kettle Hill'],
                'reachedAt' => $time,
                'distanceMeters' => 12.5,
                'isFirst' => true,
            ]],
            self::at($answer, 'data', 'activities', 'nodes', 0, 'summits'),
        );
    }

    public function testShowsThePeaksOfACountry(): void
    {
        $peaks = $this->container->get(Peaks::class);
        self::assertInstanceOf(Peaks::class, $peaks);
        $at = new DateTimeImmutable('2026-12-01T09:00:00Z');
        $peaks->refresh('HU', [TestPeak::of('Kettle Hill', 47.5, 19.25, 437, 'node/1')], $at);

        $answer = $this->query('{ hu: peaks(country: "HU") { id name elevationMeters latitude longitude isReached }'
            . ' at: peaks(country: "AT") { id } }');

        self::assertSame([
            'hu' => [[
                'id' => 'node/1',
                'name' => 'Kettle Hill',
                'elevationMeters' => 437,
                'latitude' => 47.5,
                'longitude' => 19.25,
                'isReached' => false,
            ]],
            'at' => [],
        ], self::at($answer, 'data'));
    }

    public function testShowsTheTowns(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($activity);
        $towns = $this->container->get(Towns::class);
        $visits = $this->container->get(TownVisits::class);
        self::assertInstanceOf(Towns::class, $towns);
        self::assertInstanceOf(TownVisits::class, $visits);
        $town = TestTown::of('Riverton', 47.5, 47.6, 19.0, 19.1);
        $at = new DateTimeImmutable('2026-12-01T09:00:00Z');
        $passed = TestTown::of('Lakeside', 47.6, 47.7, 19.0, 19.1);
        $entered = [
            new TownVisit($town->id, $town->name, $at, $at),
            new TownVisit($passed->id, $passed->name, $at, null),
        ];
        $towns->refresh('HU', [$town, $passed], $at);
        $visits->record($activity->id, new Area(47.5, 47.6, 19.0, 19.1), $entered, $at);

        $answer = $this->query('{ townsStatus { countries { country towns refreshedAt } }'
            . ' activities { nodes { towns { town { id name country } enteredAt isFirst } } } }');

        $time = '2026-12-01T09:00:00.000+00:00';
        self::assertSame(
            ['countries' => [['country' => 'HU', 'towns' => 2, 'refreshedAt' => $time]]],
            self::at($answer, 'data', 'townsStatus'),
        );
        self::assertSame(
            [[
                'town' => ['id' => $town->id, 'name' => 'Riverton', 'country' => 'HU'],
                'enteredAt' => $time,
                'isFirst' => true,
            ]],
            self::at($answer, 'data', 'activities', 'nodes', 0, 'towns'),
        );
    }

    public function testShowsTheWeatherOfAnActivity(): void
    {
        $known = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($known);
        $this->activities()->add(TestActivity::fromGarmin('2', '2026-11-30T08:00:00Z', 'Indoors'));
        $weathers = $this->container->get(ActivityWeathers::class);
        self::assertInstanceOf(ActivityWeathers::class, $weathers);
        $weathers->record($known->id, new ActivityWeather(7.5, 4.2, 11.1, 5.4, 3.6, 8.3, 325, Sky::Rain));

        $answer = $this->query('{ activities { nodes { weather { temperatureCelsius lowestCelsius highestCelsius'
            . ' feelsLikeCelsius sky daylight wind { metersPerSecond gustsMetersPerSecond directionDegrees } } } } }');

        self::assertSame([
            ['weather' => [
                'temperatureCelsius' => 7.5,
                'lowestCelsius' => 4.2,
                'highestCelsius' => 11.1,
                'feelsLikeCelsius' => 5.4,
                'sky' => 'RAIN',
                'daylight' => true,
                'wind' => ['metersPerSecond' => 3.6, 'gustsMetersPerSecond' => 8.3, 'directionDegrees' => 325],
            ]],
            ['weather' => null],
        ], self::at($answer, 'data', 'activities', 'nodes'));
    }

    public function testShowsWhereAnActivityStartedAndEnded(): void
    {
        $known = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $this->activities()->add($known);
        $this->activities()->add(TestActivity::fromGarmin('2', '2026-11-30T08:00:00Z', 'Indoors'));
        $ends = $this->container->get(ActivityEnds::class);
        self::assertInstanceOf(ActivityEnds::class, $ends);
        $ends->record(
            $known->id,
            new TrackEnds(Position::fromTrusted(10.5, 20.25), Position::fromTrusted(10.75, 20.5)),
            new Route([]),
            $known->startedAt,
        );

        $answer = $this->query(
            '{ activities { nodes { ends { start { latitude longitude } end { latitude longitude } } } } }',
        );

        self::assertSame([
            ['ends' => [
                'start' => ['latitude' => 10.5, 'longitude' => 20.25],
                'end' => ['latitude' => 10.75, 'longitude' => 20.5],
            ]],
            ['ends' => null],
        ], self::at($answer, 'data', 'activities', 'nodes'));
    }

    public function testGivesEveryActivityAtOnce(): void
    {
        $known = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride', climb: null);
        $this->activities()->add($known);
        $this->activities()->add(TestActivity::fromGarmin('2', '2026-11-30T08:00:00Z', 'Not read yet'));
        $ends = $this->container->get(ActivityEnds::class);
        self::assertInstanceOf(ActivityEnds::class, $ends);
        $ends->record(
            $known->id,
            new TrackEnds(Position::fromTrusted(10.5, 20.25), Position::fromTrusted(10.75, 20.5)),
            new Route(['_p~iF~ps|U_ulLnnqC_mqNvxq`@']),
            new DateTimeImmutable('2026-12-01T18:00:00Z'),
        );

        $answer = $this->query('{ activityOverview { id name sport startedAt endedAt durationSeconds distanceMeters'
            . ' elevationGainMeters ends { start { latitude longitude } end { latitude longitude } } route'
            . ' isOffSite } }');

        self::assertEquals([
            'id' => $known->id->asString(),
            'name' => 'Ride',
            'sport' => 'cycling',
            'startedAt' => '2026-12-01T08:00:00.000+00:00',
            'endedAt' => '2026-12-01T18:00:00.000+00:00',
            'durationSeconds' => 3600,
            'distanceMeters' => 20000,
            'elevationGainMeters' => null,
            'ends' => [
                'start' => ['latitude' => 10.5, 'longitude' => 20.25],
                'end' => ['latitude' => 10.75, 'longitude' => 20.5],
            ],
            'route' => ['_p~iF~ps|U_ulLnnqC_mqNvxq`@'],
            'isOffSite' => false,
        ], self::at($answer, 'data', 'activityOverview', 0));
        self::assertNull(self::at($answer, 'data', 'activityOverview', 1, 'ends'));
        self::assertNull(self::at($answer, 'data', 'activityOverview', 1, 'route'));
        self::assertNull(self::at($answer, 'data', 'activityOverview', 1, 'endedAt'));
    }

    public function testGivesTheRouteOfOneActivity(): void
    {
        $known = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride');
        $unread = TestActivity::fromGarmin('2', '2026-11-30T08:00:00Z', 'Not read yet');
        $this->activities()->add($known);
        $this->activities()->add($unread);
        $ends = $this->container->get(ActivityEnds::class);
        self::assertInstanceOf(ActivityEnds::class, $ends);
        $ends->record($known->id, null, new Route(['_p~iF~ps|U_ulLnnqC_mqNvxq`@']), $known->startedAt);

        $answer = $this->query(sprintf(
            '{ read: activity(id: "%s") { route } unread: activity(id: "%s") { route } }',
            $known->id->asString(),
            $unread->id->asString(),
        ));

        self::assertSame([
            'read' => ['route' => ['_p~iF~ps|U_ulLnnqC_mqNvxq`@']],
            'unread' => ['route' => null],
        ], self::at($answer, 'data'));
    }

    public function testShowsTheRoutesOnTheSiteAndTakesThemOff(): void
    {
        $status = ' isShown routeCount renewedAt ';
        $show = "mutation (\$isShown: Boolean!) { showSiteRoutes(isShown: \$isShown) { siteRoutes { $status }"
            . ' userErrors { code } } }';
        $off = ['isShown' => false, 'routeCount' => 0, 'renewedAt' => null];
        $on = ['isShown' => true, 'routeCount' => 0, 'renewedAt' => '2026-12-12T12:00:00.000+00:00'];

        self::assertSame($off, self::at($this->query("{ siteRoutes { $status } }"), 'data', 'siteRoutes'));
        self::assertSame(
            ['siteRoutes' => $on, 'userErrors' => []],
            self::at($this->query($show, ['isShown' => true]), 'data', 'showSiteRoutes'),
        );
        self::assertSame($on, self::at($this->query("{ siteRoutes { $status } }"), 'data', 'siteRoutes'));
        self::assertSame(
            $off,
            self::at($this->query($show, ['isShown' => false]), 'data', 'showSiteRoutes', 'siteRoutes'),
        );
    }

    public function testKeepsAnActivityOffTheSite(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Owl Rock');
        $this->activities()->add($activity);
        $id = ['id' => $activity->id->asString()];
        $answer = '{ activity { isOffSite pendingTitlePushes { target } } userErrors { path code } }';

        // off when nothing else is said
        $kept = $this->query("mutation (\$id: ID!) { keepActivityOffSite(id: \$id) $answer }", $id);
        self::assertSame(
            ['activity' => ['isOffSite' => true, 'pendingTitlePushes' => []], 'userErrors' => []],
            self::at($kept, 'data', 'keepActivityOffSite'),
        );
        self::assertSame([], $this->jobs());

        $back = $this->query("mutation (\$id: ID!) { keepActivityOffSite(id: \$id, isOff: false) $answer }", $id);
        self::assertFalse(self::at($back, 'data', 'keepActivityOffSite', 'activity', 'isOffSite'));

        $unknown = $this->query("mutation { keepActivityOffSite(id: \"nope\") $answer }");
        self::assertSame(
            ['activity' => null, 'userErrors' => [['path' => ['id'], 'code' => 'NOT_FOUND']]],
            self::at($unknown, 'data', 'keepActivityOffSite'),
        );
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
        $jobs = $this->jobs();
        self::assertCount(1, $jobs);

        return $jobs[0];
    }

    /**
     * @return list<object>
     * @phpstan-impure
     */
    private function jobs(): array
    {
        $jobs = $this->container->get('messenger.transport.jobs');
        self::assertInstanceOf(InMemoryTransport::class, $jobs);

        return array_map(static fn (Envelope $e): object => $e->getMessage(), array_values($jobs->getSent()));
    }


    public function testShowsTheGarminKeyAndTheTitleTargetsFromConnections(): void
    {
        $key = $this->container->get(FakeGarminKey::class);
        self::assertInstanceOf(FakeGarminKey::class, $key);
        $key->key = 'the-key';
        $key->expiresAt = new DateTimeImmutable('2027-12-12T00:00:00Z');
        $strava = $this->container->get(StravaTarget::class);
        self::assertInstanceOf(StravaTarget::class, $strava);
        $strava->connected = false;

        self::assertSame(
            ['keySet' => true, 'keyExpiresAt' => '2027-12-12T00:00:00.000+00:00'],
            self::at($this->query('{ garminStatus { keySet keyExpiresAt } }'), 'data', 'garminStatus'),
        );
        self::assertSame(
            [['name' => 'strava', 'connected' => false], ['name' => 'ridewithgps', 'connected' => true]],
            self::at($this->query('{ titleTargets { name connected } }'), 'data', 'titleTargets'),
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
