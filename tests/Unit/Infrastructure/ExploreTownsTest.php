<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\ReachedTown;
use App\Infrastructure\ExploreTowns;
use App\Tests\Fakes\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The towns read from the answers of the service explore, and what is no answer. */
final class ExploreTownsTest extends TestCase
{
    private const string FIRST = '01a00000-0000-7000-8000-000000000001';
    private const string SECOND = '01a00000-0000-7000-8000-000000000002';

    public function testTheTownsOfEachActivity(): void
    {
        $request = [];
        $http = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$request): MockResponse {
                $request = [$method, $url, json_encode($options['headers'] ?? null)];

                return self::answer(true);
            },
        );

        $towns = self::towns($http)->known();

        self::assertNotNull($towns);
        self::assertSame(['POST', 'http://explore.test/graphql/admin'], array_slice($request, 0, 2));
        self::assertStringContainsString('Bearer secret', $request[2] ?? '');
        [$first, $second] = [ActivityId::fromStored(self::FIRST), ActivityId::fromStored(self::SECOND)];
        $riverton = new ReachedTown('relation/1', 'Riverton', true);
        self::assertEquals([$riverton, new ReachedTown('relation/2', 'Lakeside', false)], $towns->of($first));
        self::assertSame([], $towns->of($second));
        self::assertSame(2, $towns->countOf([$first, $second, $first]));
        self::assertTrue($towns->hasAll([$first, $second]), 'one without towns was looked up');
        self::assertFalse($towns->hasAll([$first, ActivityId::fromStored('01a00000-0000-7000-8000-000000000003')]));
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
            '{"data": {"placesReached": {"isCurrent": true, "activities": [{"id": "a"}]}}}',
        )];
    }

    #[DataProvider('noAnswers')]
    public function testNoAnswerIsNotNoTowns(MockResponse $answer): void
    {
        self::assertNull(self::towns(new MockHttpClient($answer))->known());
    }

    public function testAskedOnceAMinute(): void
    {
        $http = new MockHttpClient([new MockResponse('', ['http_code' => 502]), self::answer(true)]);
        $clock = new FrozenClock();
        $towns = self::towns($http, $clock);

        self::assertNull($towns->known());
        $clock->setTo($clock->now()->modify('+59 seconds'));
        self::assertNull($towns->known());
        self::assertSame(1, $http->getRequestsCount());
        $clock->setTo($clock->now()->modify('+1 second'));
        self::assertNotNull($towns->known());
        self::assertNotNull($towns->known());
        self::assertSame(2, $http->getRequestsCount());
    }

    private static function towns(MockHttpClient $http, FrozenClock $clock = new FrozenClock()): ExploreTowns
    {
        return new ExploreTowns($http, $clock, new NullLogger(), 'http://explore.test/graphql/admin', 'secret');
    }

    private static function answer(bool $isCurrent): MockResponse
    {
        $town = static fn (int $number, string $name, bool $isFirst): array => [
            'town' => ['id' => "relation/$number", 'name' => $name],
            'isFirst' => $isFirst,
        ];

        return new MockResponse(json_encode(['data' => ['placesReached' => [
            'isCurrent' => $isCurrent,
            'activities' => [
                ['id' => self::FIRST, 'towns' => [$town(1, 'Riverton', true), $town(2, 'Lakeside', false)]],
                ['id' => self::SECOND, 'towns' => []],
            ],
        ]]]));
    }
}
