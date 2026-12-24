<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Position;
use App\Domain\Town;
use App\Domain\TownsUnavailable;
use App\Infrastructure\OverpassBorders;
use App\Infrastructure\OverpassTowns;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Overpass's answers as its documentation describes them, made up. */
final class OverpassTownsTest extends TestCase
{
    public function testReadsTheTownsWithTheirBorders(): void
    {
        $asked = '';
        $answer = str_split(self::answer(
            self::element(1, 'Riverton', 47.5),
            self::element(2, 'Općina Lakeside', 47.6),
            self::element(3, 'Gradville', 47.7),
            ['type' => 'relation', 'id' => 4, 'tags' => ['name' => 'No border']],
            ['type' => 'relation', 'id' => 5, 'members' => []],
        ), 50);
        $http = new MockHttpClient(static function (string $method, string $url, array $o) use (&$asked, $answer) {
            $body = $o['body'] ?? '';
            $asked = $method . ' ' . $url . ' ' . (is_string($body) ? urldecode($body) : '');

            return new MockResponse($answer);
        });

        $towns = iterator_to_array(self::source($http)->townsOf('HU'), false);

        self::assertSame(
            [['relation/1', 'Riverton'], ['relation/2', 'Lakeside'], ['relation/3', 'Gradville']],
            array_map(static fn (Town $t): array => [$t->id, $t->name], $towns),
        );
        self::assertTrue($towns[0]->outline->holds(Position::fromTrusted(47.55, 19.05)));
        self::assertFalse($towns[1]->outline->holds(Position::fromTrusted(47.55, 19.05)));
        self::assertStringStartsWith('POST https://map.test/api data=', $asked);
        self::assertStringContainsString('area["ISO3166-1"="HU"]', $asked);
        self::assertStringContainsString('[admin_level=8]', $asked);
    }

    public function testAsksForACapitalThatIsACountyToo(): void
    {
        $asked = '';
        $http = new MockHttpClient(static function (string $method, string $url, array $o) use (&$asked): MockResponse {
            $body = $o['body'] ?? '';
            $asked = is_string($body) ? urldecode($body) : '';

            return new MockResponse(self::answer(self::element(1, 'Grad Capital', 47.5)));
        });

        $towns = iterator_to_array(self::source($http)->townsOf('HR'), false);

        self::assertSame('Capital', $towns[0]->name);
        self::assertStringContainsString('[admin_level~"^[467]$"]', $asked);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function badAnswers(): iterable
    {
        yield 'busy' => [new MockResponse('at capacity', ['http_code' => 504])];
        yield 'down' => [new MockResponse('', ['error' => 'no route'])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'broken off' => [new MockResponse(substr(self::answer(self::element(1, 'A', 47.5)), 0, -30))];
        yield 'cut short' => [new MockResponse(substr(self::answer(self::element(1, 'A', 47.5)), 0, -1)
            . ', "remark": "runtime error: Query timed out"}')];
        yield 'nothing' => [new MockResponse('{"elements": []}')];
    }

    #[DataProvider('badAnswers')]
    public function testAnythingButAWholeListIsUnavailable(MockResponse $answer): void
    {
        $this->expectException(TownsUnavailable::class);

        iterator_to_array(self::source(new MockHttpClient($answer))->townsOf('HU'), false);
    }

    /** @return iterable<string, array{int, bool}> */
    public static function statuses(): iterable
    {
        yield 'too many requests' => [429, true];
        yield 'at capacity' => [502, true];
        yield 'a bad question' => [400, false];
    }

    #[DataProvider('statuses')]
    public function testTellsABusyServerFromOneThatRefuses(int $status, bool $busy): void
    {
        $http = new MockHttpClient(new MockResponse('', ['http_code' => $status]));
        try {
            iterator_to_array(self::source($http)->townsOf('HU'), false);
            self::fail('It gave towns.');
        } catch (TownsUnavailable $e) {
            self::assertSame($busy, $e->busy);
        }
    }

    public function testRefusesWhatIsNotACountryCode(): void
    {
        $this->expectException(TownsUnavailable::class);

        $http = new MockHttpClient(static fn () => self::fail('no request'));
        iterator_to_array(self::source($http)->townsOf('HU"];out;'), false);
    }

    private static function source(MockHttpClient $http): OverpassTowns
    {
        return new OverpassTowns(new OverpassBorders($http, 'https://map.test/api'));
    }

    /** @return array<string, mixed> a tenth of a degree high and wide, its border in two lines */
    private static function element(int $id, string $name, float $south): array
    {
        $place = static fn (float $latitude, float $longitude): array => ['lat' => $latitude, 'lon' => $longitude];

        return ['type' => 'relation', 'id' => $id, 'tags' => ['name' => $name], 'members' => [
            ['type' => 'node', 'ref' => 9, 'role' => 'admin_centre', 'lat' => 1.0, 'lon' => 1.0],
            ['type' => 'way', 'ref' => 1, 'role' => 'outer', 'geometry' => [
                $place($south, 19.0),
                $place($south + 0.1, 19.0),
                $place($south + 0.1, 19.1),
            ]],
            ['type' => 'way', 'ref' => 2, 'role' => 'outer', 'geometry' => [
                $place($south, 19.0),
                $place($south, 19.1),
                $place($south + 0.1, 19.1),
            ]],
        ]];
    }

    /** @param array<string, mixed> ...$elements */
    private static function answer(array ...$elements): string
    {
        return json_encode(['version' => 0.6, 'elements' => array_values($elements)]);
    }
}
