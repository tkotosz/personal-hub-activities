<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Activity;
use App\Domain\ListingOutcome;
use App\Domain\PushOutcome;
use App\Infrastructure\ConnectionTokens;
use App\Infrastructure\RequestPacer;
use App\Infrastructure\RideWithGpsApi;
use App\Tests\Fakes\ConnectionsStandIn;
use App\Tests\TestActivity;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\parse_url;

/**
 * Ride with GPS's API as its documentation describes it
 * (https://ridewithgps.com/api/v1/doc/endpoints/trips.md), in made-up answers.
 */
final class RideWithGpsApiTest extends TestCase
{
    private const string BASE = 'https://rwgps.test';

    /** @var list<string> */
    private array $requests = [];
    private ConnectionsStandIn $connections;

    protected function setUp(): void
    {
        $this->connections = new ConnectionsStandIn();
    }

    public function testConnectionsNotAnsweringIsTriedAgainLater(): void
    {
        $this->connections->down('ride-with-gps');
        $api = $this->api(static fn (): MockResponse => self::fail('no request'));

        self::assertSame(PushOutcome::Failed, $api->push(self::ride('R'), '77')->outcome);
        self::assertSame(ListingOutcome::Failed, $api->copies()->outcome);
    }

    public function testTakesEveryActivityButVirtualRides(): void
    {
        $api = $this->api(static fn (): MockResponse => self::fail('no request'));

        $of = static fn (string $sport): Activity
            => TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'R', sport: $sport);

        self::assertTrue($api->takes($of('road_biking')));
        self::assertTrue($api->takes($of('walking')));
        self::assertFalse($api->takes($of('virtual_ride')));
    }

    public function testListsEveryTripToTheLastPageTheAnswerNames(): void
    {
        $this->connected();
        $api = $this->api(static fn (string $method, string $url): MockResponse => new MockResponse(json_encode([
            'trips' => self::trips(str_contains($url, 'page=1&') ? 1 : 201, 200),
            'meta' => ['pagination' => ['record_count' => 400, 'page_count' => 2]],
        ])));

        $listing = $api->copies();

        self::assertSame(ListingOutcome::Complete, $listing->outcome);
        self::assertCount(400, $listing->copies);
        self::assertSame('1', $listing->copies[0]->externalId);
        self::assertSame('2026-12-01T08:00:00+00:00', $listing->copies[0]->startedAt->format(DATE_ATOM));
        self::assertSame([
            'GET /api/v1/trips.json page=1&page_size=200',
            'GET /api/v1/trips.json page=2&page_size=200',
        ], $this->requests);
    }

    public function testAShortPageIsTheLastWhenTheAnswerNamesNoPageCount(): void
    {
        $this->connected();
        $api = $this->api(static fn (string $method, string $url): MockResponse => new MockResponse(json_encode([
            'trips' => str_contains($url, 'page=1&') ? self::trips(1, 200) : self::trips(201, 3),
        ])));

        $listing = $api->copies();

        self::assertSame(ListingOutcome::Complete, $listing->outcome);
        self::assertCount(203, $listing->copies);
        self::assertCount(2, $this->requests);
    }

    public function testATripListedTwiceWhileReadingCountsOnceAndOneWithoutAStartIsLeftOut(): void
    {
        $this->connected();
        $api = $this->api(static fn (string $method, string $url): MockResponse => new MockResponse(json_encode([
            'trips' => str_contains($url, 'page=1&')
                ? self::trips(1, 200)
                : [self::trip(200, '2026-12-01T08:00:00Z'), ['id' => 999, 'departed_at' => null]],
        ])));

        self::assertCount(200, $api->copies()->copies);
    }

    public function testAPageThatFailsHalfwayFailsTheWholeList(): void
    {
        $this->connected();
        $api = $this->api(static fn (string $method, string $url): MockResponse => str_contains($url, 'page=1&')
            ? new MockResponse(json_encode(['trips' => self::trips(1, 200)]))
            : new MockResponse('', ['http_code' => 500]));

        $listing = $api->copies();

        self::assertSame(ListingOutcome::Failed, $listing->outcome);
        self::assertSame([], $listing->copies);
    }

    public function testAnAnswerWithoutATripListFails(): void
    {
        $this->connected();
        $api = $this->api(static fn (): MockResponse => new MockResponse(json_encode(['error' => 'busy'])));

        self::assertSame(ListingOutcome::Failed, $api->copies()->outcome);
    }

    public function testAListOfMoreThanFiftyPagesIsNotRead(): void
    {
        $this->connected();
        $fullPage = json_encode(['trips' => self::trips(1, 200)]);
        $api = $this->api(static fn (): MockResponse => new MockResponse($fullPage));

        self::assertSame(ListingOutcome::Failed, $api->copies()->outcome);
        self::assertCount(50, $this->requests);
    }

    public function testARevokedTokenWhileListingMeansNotConnected(): void
    {
        $this->connected();
        $api = $this->api(static fn (): MockResponse => new MockResponse('', ['http_code' => 401]));

        self::assertSame(ListingOutcome::NotConnected, $api->copies()->outcome);
    }

    public function testWithoutAConnectionNothingIsListed(): void
    {
        $api = $this->api(static fn (): MockResponse => self::fail('no request'));

        self::assertSame(ListingOutcome::NotConnected, $api->copies()->outcome);
    }

    public function testRenamesTheLinkedTripAndGivesItsIdBack(): void
    {
        $this->connected();
        $sent = null;
        $api = $this->api(function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);

            return new MockResponse('{"trip": {}}');
        });

        $result = $api->push(
            TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Lake loop', description: 'Windy'),
            '77',
        );

        self::assertSame(PushOutcome::Pushed, $result->outcome);
        self::assertSame('77', $result->externalId);
        self::assertSame(['PUT /api/v1/trips/77.json '], $this->requests);
        self::assertSame(['trip' => ['name' => 'Lake loop', 'description' => 'Windy']], $sent);
    }

    public function testAnEmptyDescriptionIsNotSent(): void
    {
        $this->connected();
        $sent = null;
        $api = $this->api(function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);

            return new MockResponse('{"trip": {}}');
        });

        $api->push(self::ride('Lake loop'), '77');

        self::assertSame(['trip' => ['name' => 'Lake loop']], $sent);
    }

    public function testADescriptionClearedInGarminEmptiesTheTrips(): void
    {
        $this->connected();
        $sent = null;
        $api = $this->api(function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);

            return new MockResponse('{"trip": {}}');
        });

        $cleared = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Lake loop', garminDescription: '');
        $api->push($cleared, '77');

        self::assertSame(['trip' => ['name' => 'Lake loop', 'description' => '']], $sent);
    }

    public function testATripNotLinkedYetIsNotSearchedFor(): void
    {
        $this->connected();
        $api = $this->api(static fn (): MockResponse => self::fail('no request'));

        self::assertSame(PushOutcome::NotThereYet, $api->push(self::ride('R'))->outcome);
    }

    public function testALinkedTripGoneThereIsGone(): void
    {
        $this->connected();
        $api = $this->api(static fn (): MockResponse => new MockResponse('', ['http_code' => 404]));

        $result = $api->push(self::ride('R'), '77');

        self::assertSame(PushOutcome::Gone, $result->outcome);
        self::assertNull($result->externalId);
    }

    public function testWithoutAConnectionNothingIsSent(): void
    {
        $api = $this->api(static fn (): MockResponse => self::fail('no request'));

        self::assertSame(PushOutcome::NotConnected, $api->push(self::ride('R'), '77')->outcome);
    }

    public function testARevokedTokenMeansNotConnected(): void
    {
        $this->connected();
        $api = $this->api(static fn (): MockResponse => new MockResponse('', ['http_code' => 401]));

        self::assertSame(PushOutcome::NotConnected, $api->push(self::ride('R'), '77')->outcome);
    }

    public function testAnotherRefusalIsAFailure(): void
    {
        $this->connected();
        $api = $this->api(static fn (): MockResponse => new MockResponse('', ['http_code' => 422]));

        self::assertSame(PushOutcome::Failed, $api->push(self::ride('R'), '77')->outcome);
    }

    /** @param callable(string, string, array<mixed>): MockResponse $answer */
    private function api(callable $answer): RideWithGpsApi
    {
        $record = function (string $method, string $url, array $options) use ($answer): MockResponse {
            $path = parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);
            $this->requests[] = sprintf(
                '%s %s %s',
                $method,
                is_string($path) ? $path : '',
                is_string($query) ? $query : '',
            );

            return $answer($method, $url, $options);
        };

        return new RideWithGpsApi(
            new MockHttpClient($record),
            new ConnectionTokens($this->connections->client(), new NullLogger()),
            new NullLogger(),
            self::BASE,
            new RequestPacer(0),
        );
    }

    private function connected(): void
    {
        $this->connections->credential(
            'ride-with-gps',
            ['kind' => 'oauth2', 'accessToken' => 'tok', 'expiresAt' => null],
        );
    }

    /** @return array<string, mixed> */
    private static function trip(int $id, string $departedAt): array
    {
        return ['id' => $id, 'name' => 'Trip ' . $id, 'departed_at' => $departedAt];
    }

    /** @return list<array<string, mixed>> $count trips from id $first on, each departing a minute after the one before */
    private static function trips(int $first, int $count): array
    {
        return array_map(
            static fn (int $id): array => self::trip(
                $id,
                new DateTimeImmutable('2026-12-01T08:00:00Z')
                    ->modify(sprintf('+%d minutes', $id - 1))
                    ->format(DATE_ATOM),
            ),
            range($first, $first + $count - 1),
        );
    }

    private static function ride(string $name): Activity
    {
        return TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', $name);
    }
}
