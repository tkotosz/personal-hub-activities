<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Activity;
use App\Domain\LocateOutcome;
use App\Domain\PushOutcome;
use App\Infrastructure\ConnectionTokens;
use App\Infrastructure\RequestPacer;
use App\Infrastructure\RideWithGpsApi;
use App\Tests\Fakes\ConnectionsStandIn;
use App\Tests\TestActivity;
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

        self::assertSame(PushOutcome::Failed, $api->push(self::ride('R'))->outcome);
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

    public function testLocateFindsTheTripWithoutRenamingIt(): void
    {
        $this->connected();
        $api = $this->api(static fn (string $method): MockResponse => $method === 'GET'
            ? new MockResponse(json_encode(['trips' => [
                self::trip(31, '2026-12-01T10:00:00+01:00'),
                self::trip(32, '2026-12-01T09:00:20+01:00'),
            ]]))
            : self::fail('nothing is renamed'));

        $result = $api->locate(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Lake loop'));

        self::assertSame(LocateOutcome::Found, $result->outcome);
        self::assertSame('32', $result->externalId);
    }

    public function testLocateWithoutATripFindsNothing(): void
    {
        $this->connected();
        $api = $this->api(static fn (string $method): MockResponse => $method === 'GET'
            ? new MockResponse(json_encode(['trips' => [self::trip(31, '2026-12-01T10:00:00+01:00')]]))
            : self::fail('nothing is renamed'));

        self::assertSame(
            LocateOutcome::NotFound,
            $api->locate(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Lake loop'))->outcome,
        );
    }

    public function testRenamesTheTripThatDepartedAtTheSameTime(): void
    {
        $this->connected();
        $sent = null;
        $api = $this->api(function (string $method, string $url, array $options) use (&$sent): MockResponse {
            if ($method === 'GET') {
                return new MockResponse(json_encode(['trips' => [
                    self::trip(31, '2026-12-01T10:00:00+01:00'),
                    self::trip(32, '2026-12-01T09:00:20+01:00'),
                ]]));
            }
            $sent = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);

            return new MockResponse('{"trip": {}}');
        });

        $result = $api->push(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Lake loop', description: 'Windy'));

        self::assertSame(PushOutcome::Pushed, $result->outcome);
        self::assertSame('32', $result->externalId);
        self::assertSame([
            'GET /api/v1/trips.json page=1&page_size=200',
            'PUT /api/v1/trips/32.json ',
        ], $this->requests);
        self::assertSame(['trip' => ['name' => 'Lake loop', 'description' => 'Windy']], $sent);
    }

    public function testRenamesAKnownTripWithoutSearchingAndGivesItsIdBack(): void
    {
        $this->connected();
        $api = $this->api(static fn (): MockResponse => new MockResponse('{"trip": {}}'));

        $result = $api->push(self::ride('R'), '77');

        self::assertSame(PushOutcome::Pushed, $result->outcome);
        self::assertSame('77', $result->externalId);
        self::assertSame(['PUT /api/v1/trips/77.json '], $this->requests);
    }

    public function testReadsOnUntilAPageIsAllOlderThanADay(): void
    {
        $this->connected();
        $api = $this->api(static function (string $method, string $url): MockResponse {
            $recent = array_map(
                static fn (int $i): array => self::trip(100 + $i, '2026-12-10T08:00:00Z'),
                range(1, 200),
            );
            $old = array_map(static fn (int $i): array => self::trip(500 + $i, '2026-11-01T08:00:00Z'), range(1, 200));

            return new MockResponse(json_encode(['trips' => str_contains($url, 'page=1&') ? $recent : $old]));
        });

        self::assertSame(PushOutcome::NotThereYet, $api->push(self::ride('R'))->outcome);
        self::assertSame([
            'GET /api/v1/trips.json page=1&page_size=200',
            'GET /api/v1/trips.json page=2&page_size=200',
        ], $this->requests);
    }

    public function testWithoutAConnectionNothingIsSent(): void
    {
        $api = $this->api(static fn (): MockResponse => self::fail('no request'));

        self::assertSame(PushOutcome::NotConnected, $api->push(self::ride('R'))->outcome);
    }

    public function testARevokedTokenMeansNotConnected(): void
    {
        $this->connected();
        $api = $this->api(static fn (string $method): MockResponse => $method === 'GET'
            ? new MockResponse(json_encode(['trips' => [self::trip(1, '2026-12-01T08:00:00Z')]]))
            : new MockResponse('', ['http_code' => 401]));

        self::assertSame(PushOutcome::NotConnected, $api->push(self::ride('R'))->outcome);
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

    private static function ride(string $name): Activity
    {
        return TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', $name);
    }
}
