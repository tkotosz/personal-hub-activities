<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Peak;
use App\Domain\PeaksUnavailable;
use App\Infrastructure\OverpassPeaks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Overpass's answers as its documentation describes them, made up. */
final class OverpassPeaksTest extends TestCase
{
    public function testReadsNamedPeaksAndPasses(): void
    {
        $asked = '';
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked) {
            $body = $options['body'] ?? '';
            $asked = $method . ' ' . $url . ' ' . (is_string($body) ? urldecode($body) : '');

            return new MockResponse(self::answer(
                ['id' => 1, 'lat' => 47.5, 'lon' => 19, 'tags' => ['natural' => 'peak', 'name' => 'A', 'ele' => '437']],
                ['id' => 2, 'lat' => 47.6, 'lon' => 19.1, 'tags' => ['natural' => 'volcano', 'name' => 'B']],
                ['id' => 3, 'lat' => 47.7, 'lon' => 19.2, 'tags' => ['natural' => 'saddle', 'name' => 'C']],
                ['id' => 4, 'lat' => 47.8, 'lon' => 19.3, 'tags' => ['mountain_pass' => 'yes', 'name' => 'D']],
                ['id' => 5, 'lat' => 47.8, 'lon' => 19.3, 'tags' => ['natural' => 'peak']],
                ['id' => 6, 'tags' => ['natural' => 'peak', 'name' => 'No place']],
                ['id' => 4, 'lat' => 47.8, 'lon' => 19.3, 'tags' => ['mountain_pass' => 'yes', 'name' => 'D']],
            ));
        });

        $peaks = new OverpassPeaks($http, 'https://map.test/api')->peaksOf('HU');

        self::assertSame(
            [['node/1', 'peak', 'A', 437], ['node/2', 'peak', 'B', null], ['node/3', 'pass', 'C', null],
                ['node/4', 'pass', 'D', null]],
            array_map(static fn (Peak $p): array => [$p->id, $p->kind->value, $p->name, $p->elevationMeters], $peaks),
        );
        self::assertSame(19.0, $peaks[0]->position->longitude);
        self::assertStringStartsWith('POST https://map.test/api data=', $asked);
        self::assertStringContainsString('area["ISO3166-1"="HU"]', $asked);
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function heights(): iterable
    {
        yield 'meters' => ['437', 437];
        yield 'with decimals' => ['437.6', 438];
        yield 'with a comma' => ['437,4', 437];
        yield 'with the unit' => ['437 m', 437];
        yield 'below the sea' => ['-12', -12];
        yield 'feet' => ["1200'", null];
        yield 'words' => ['about 400', null];
    }

    #[DataProvider('heights')]
    public function testReadsTheHeightAsPeopleWriteIt(string $written, ?int $meters): void
    {
        $http = new MockHttpClient(new MockResponse(self::answer(
            ['id' => 1, 'lat' => 1, 'lon' => 19, 'tags' => ['natural' => 'peak', 'name' => 'A', 'ele' => $written]],
        )));

        self::assertSame($meters, new OverpassPeaks($http, 'https://map.test/api')->peaksOf('HU')[0]->elevationMeters);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function badAnswers(): iterable
    {
        yield 'busy' => [new MockResponse('at capacity', ['http_code' => 504])];
        yield 'down' => [new MockResponse('', ['error' => 'no route'])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'cut short' => [new MockResponse('{"elements": [{"id": 1}], "remark": "runtime error: timed out"}')];
        yield 'nothing' => [new MockResponse('{"elements": []}')];
    }

    #[DataProvider('badAnswers')]
    public function testAnythingButAWholeListIsUnavailable(MockResponse $answer): void
    {
        $this->expectException(PeaksUnavailable::class);

        new OverpassPeaks(new MockHttpClient($answer), 'https://map.test/api')->peaksOf('HU');
    }

    /** @return iterable<string, array{int, bool}> */
    public static function statuses(): iterable
    {
        yield 'too many requests' => [429, true];
        yield 'at capacity' => [502, true];
        yield 'timed out' => [504, true];
        yield 'a bad question' => [400, false];
    }

    #[DataProvider('statuses')]
    public function testTellsABusyServerFromOneThatRefuses(int $status, bool $busy): void
    {
        $http = new MockHttpClient(new MockResponse('', ['http_code' => $status]));
        try {
            new OverpassPeaks($http, 'https://map.test/api')->peaksOf('HU');
            self::fail('It gave peaks.');
        } catch (PeaksUnavailable $e) {
            self::assertSame($busy, $e->busy);
        }
    }

    public function testRefusesWhatIsNotACountryCode(): void
    {
        $this->expectException(PeaksUnavailable::class);

        new OverpassPeaks(new MockHttpClient(static fn () => self::fail('no request')), 'https://map.test/api')
            ->peaksOf('HU"];out;');
    }

    /** @param array<string, mixed> ...$elements */
    private static function answer(array ...$elements): string
    {
        return json_encode(['version' => 0.6, 'elements' => array_values($elements)]);
    }
}
