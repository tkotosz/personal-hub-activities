<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\County;
use App\Domain\TownsUnavailable;
use App\Infrastructure\OverpassBorders;
use App\Infrastructure\OverpassCounties;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OverpassCountiesTest extends TestCase
{
    private const string EASTSHIRE = '{"type": "relation", "id": 7, "tags": {"name": "Eastshire"}, "members": ['
        . '{"type": "way", "geometry": [{"lat": 47, "lon": 18}, {"lat": 48, "lon": 18}, {"lat": 48, "lon": 20},'
        . ' {"lat": 47, "lon": 18}]}]}';

    /** @return iterable<string, array{string, string}> */
    public static function countries(): iterable
    {
        yield 'most' => ['HU', '[admin_level=6]["ISO3166-2"~"^HU-"]'];
        yield 'at another level' => ['AT', '[admin_level=4]["ISO3166-2"~"^AT-"]'];
    }

    #[DataProvider('countries')]
    public function testReadsTheCountiesByTheirCode(string $country, string $marked): void
    {
        $asked = '';
        $http = new MockHttpClient(static function (string $method, string $url, array $o) use (&$asked): MockResponse {
            $asked = is_string($o['body'] ?? null) ? urldecode($o['body']) : '';

            return new MockResponse('{"elements": [' . self::EASTSHIRE . ', ' . self::EASTSHIRE . ']}');
        });

        $counties = self::source($http)->countiesOf($country);

        self::assertSame(
            [['relation/7', 'Eastshire']],
            array_map(static fn (County $c): array => [$c->id, $c->name], $counties),
        );
        self::assertSame([[47.0, 18.0, 48.0, 18.0, 48.0, 20.0]], $counties[0]->shape->rings);
        self::assertStringContainsString($marked, $asked);
    }

    public function testACountryMayHaveNone(): void
    {
        $http = new MockHttpClient(new MockResponse('{"elements": []}'));

        self::assertSame([], self::source($http)->countiesOf('XX'));
    }

    public function testAListCutShortIsUnavailable(): void
    {
        $this->expectException(TownsUnavailable::class);

        self::source(new MockHttpClient(new MockResponse('{"elements": [], "remark": "timed out"}')))
            ->countiesOf('HU');
    }

    private static function source(MockHttpClient $http): OverpassCounties
    {
        return new OverpassCounties(new OverpassBorders($http, 'https://map.test/api'));
    }
}
