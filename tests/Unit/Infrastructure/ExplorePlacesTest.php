<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\PlacesReached;
use App\Domain\ReachedSummit;
use App\Domain\ReachedTown;
use App\Infrastructure\ExplorePlaces;
use App\Tests\Fakes\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The summits and towns read from the answers of the service explore, and what is no answer. */
final class ExplorePlacesTest extends TestCase
{
    private const string FIRST = '01a00000-0000-7000-8000-000000000001';
    private const string SECOND = '01a00000-0000-7000-8000-000000000002';

    public function testThePlacesOfEachActivity(): void
    {
        $request = [];
        $http = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$request): MockResponse {
                $request = [$method, $url, json_encode($options['headers'] ?? null)];

                return self::answer(true);
            },
        );

        $places = self::places($http)->known();

        self::assertNotNull($places);
        self::assertSame(['POST', 'http://explore.test/graphql/admin'], array_slice($request, 0, 2));
        self::assertStringContainsString('Bearer secret', $request[2] ?? '');
        [$first, $second] = [ActivityId::fromStored(self::FIRST), ActivityId::fromStored(self::SECOND)];
        self::assertEquals(new PlacesReached(
            [
                new ReachedSummit('node/1', 'Kettle Hill', 1204, false),
                new ReachedSummit('node/2', 'Low Gap', null, true),
            ],
            [new ReachedTown('relation/1', 'Riverton', true), new ReachedTown('relation/2', 'Lakeside', false)],
        ), $places->of($first));
        self::assertEquals(new PlacesReached([], []), $places->of($second));
        self::assertSame(2, $places->countSummits([$first, $second, $first]));
        self::assertSame(2, $places->countTowns([$first, $second, $first]));
        self::assertTrue($places->hasAll([$first, $second]), 'one that reached nothing was looked up');
        self::assertFalse($places->hasAll([$first, ActivityId::fromStored('01a00000-0000-7000-8000-000000000003')]));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function noAnswers(): iterable
    {
        yield 'being looked up again' => [self::answer(false)];
        yield 'down' => [new MockResponse('', ['http_code' => 502])];
        yield 'out of reach' => [new MockResponse('', ['error' => 'no route'])];
        yield 'no JSON' => [new MockResponse('<html>')];
        yield 'an error' => [new MockResponse('{"errors": [{"message": "No"}], "data": null}')];
        yield 'an older version' => [new MockResponse('{"errors": [{"message": "Cannot query field"}]}')];
        yield 'an activity without its towns' => [new MockResponse(
            '{"data": {"placesReached": {"isCurrent": true, "activities": [{"id": "a", "summits": []}]}}}',
        )];
        yield 'an activity without its summits' => [new MockResponse(
            '{"data": {"placesReached": {"isCurrent": true, "activities": [{"id": "a", "towns": []}]}}}',
        )];
    }

    #[DataProvider('noAnswers')]
    public function testNoAnswerIsNotNoPlaces(MockResponse $answer): void
    {
        self::assertNull(self::places(new MockHttpClient($answer))->known());
    }

    public function testAskedOnceAMinute(): void
    {
        $http = new MockHttpClient([new MockResponse('', ['http_code' => 502]), self::answer(true)]);
        $clock = new FrozenClock();
        $places = self::places($http, $clock);

        self::assertNull($places->known());
        $clock->setTo($clock->now()->modify('+59 seconds'));
        self::assertNull($places->known());
        self::assertSame(1, $http->getRequestsCount());
        $clock->setTo($clock->now()->modify('+1 second'));
        self::assertNotNull($places->known());
        self::assertNotNull($places->known());
        self::assertSame(2, $http->getRequestsCount());
    }

    private static function places(MockHttpClient $http, FrozenClock $clock = new FrozenClock()): ExplorePlaces
    {
        return new ExplorePlaces($http, $clock, new NullLogger(), 'http://explore.test/graphql/admin', 'secret');
    }

    private static function answer(bool $isCurrent): MockResponse
    {
        $town = static fn (int $number, string $name, bool $isFirst): array => [
            'town' => ['id' => "relation/$number", 'name' => $name],
            'isFirst' => $isFirst,
        ];

        $summit = static fn (int $number, string $name, ?int $height, bool $isFirst): array => [
            'summit' => ['id' => "node/$number", 'name' => $name, 'elevationMeters' => $height],
            'isFirst' => $isFirst,
        ];

        return new MockResponse(json_encode(['data' => ['placesReached' => [
            'isCurrent' => $isCurrent,
            'activities' => [
                [
                    'id' => self::FIRST,
                    'summits' => [$summit(1, 'Kettle Hill', 1204, false), $summit(2, 'Low Gap', null, true)],
                    'towns' => [$town(1, 'Riverton', true), $town(2, 'Lakeside', false)],
                ],
                ['id' => self::SECOND, 'summits' => [], 'towns' => []],
            ],
        ]]]));
    }
}
