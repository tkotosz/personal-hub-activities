<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\GarminActivityId;
use App\Domain\GarminUnavailable;
use App\Infrastructure\ConnectionsGarminKey;
use App\Infrastructure\HttpGarmin;
use App\Tests\Fakes\ConnectionsStandIn;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestZip;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\parse_url;

/** The Personal API as Garmin's own client uses it (answers recorded in the spike, no real data). */
final class HttpGarminTest extends TestCase
{
    private const string BASE = 'https://garmin.test';

    public function testExchangesTheKeyOnceAndReadsEveryPage(): void
    {
        $requests = [];
        $token = self::token(time() + 86400);
        $page = static fn (int $from, int $count): string => json_encode(array_map(
            static fn (int $i): array => self::item(1000 + $i),
            range($from, $from + $count - 1),
        ));
        $answer = static function (
            string $method,
            string $url,
            array $options,
        ) use (
            &$requests,
            $page,
            $token,
        ): MockResponse {
            $path = parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);
            $requests[] = $method . ' ' . (is_string($path) ? $path : '') . ' ' . (is_string($query) ? $query : '');
            if (str_contains($url, '/token')) {
                self::assertContains('Authorization: ApiKey the-key', self::headers($options));

                return new MockResponse($token);
            }
            self::assertContains('Authorization: Bearer ' . $token, self::headers($options));

            return new MockResponse(str_contains($url, 'start=0') ? $page(0, 100) : $page(100, 3));
        };
        $http = new MockHttpClient($answer);

        $listed = iterator_to_array($this->garmin($http)->activities(), false);

        self::assertCount(103, $listed);
        self::assertSame([
            'POST /personalapitoken-service/personal-api/personal-api-key/token ',
            'GET /activitylist-service/activities/search/activities start=0&limit=100',
            'GET /activitylist-service/activities/search/activities start=100&limit=100',
        ], $requests);
        $first = $listed[0];
        self::assertSame('1000', $first->id->asString());
        self::assertSame('cycling', $first->sport->asString());
        self::assertSame('2026-11-20T06:42:13+00:00', $first->startedAt->format('c'));
        self::assertSame(3725, $first->durationSeconds);
        self::assertSame(41234.5, $first->distanceMeters);
        self::assertSame('Ride 1000', $first->name->asString());
        self::assertNull($first->description);
        self::assertFalse($first->manual);
    }

    public function testSkipsAnActivityInAnUnexpectedShape(): void
    {
        $items = [self::item(1), ['activityId' => 'x'], self::item(3)];
        $http = new MockHttpClient([
            new MockResponse(self::token(time() + 86400)),
            new MockResponse(json_encode($items)),
        ]);

        $ids = array_map(
            static fn ($a): string => $a->id->asString(),
            iterator_to_array($this->garmin($http)->activities(), false),
        );

        self::assertSame(['1', '3'], $ids);
    }

    public function testWithoutAKeyGarminIsUnavailable(): void
    {
        $garmin = new HttpGarmin(
            new MockHttpClient(),
            new ConnectionsGarminKey(new ConnectionsStandIn()->missing('garmin')->client()),
            new FrozenClock(),
            new NullLogger(),
            self::BASE,
        );
        $this->expectException(GarminUnavailable::class);
        iterator_to_array($garmin->activities());
    }

    public function testARefusedKeyIsSaidPlainly(): void
    {
        try {
            $refusing = new MockHttpClient(new MockResponse('', ['http_code' => 401]));
            iterator_to_array($this->garmin($refusing)->activities());
            self::fail('Expected Garmin to be unavailable.');
        } catch (GarminUnavailable $e) {
            self::assertStringContainsString('Garmin refused the Personal API key (401)', $e->getMessage());
        }
    }

    public function testTheOriginalFileIsTheFitInsideTheZip(): void
    {
        $zip = TestZip::of(['123_ACTIVITY.fit' => 'FIT BYTES']);
        $answer = static function (string $method, string $url, array $options) use ($zip): MockResponse {
            if (str_contains($url, '/token')) {
                return new MockResponse(self::token(time() + 86400));
            }
            self::assertStringContainsString('/download-service/files/activity/123', $url);
            self::assertContains(
                'Accept: application/zip, application/x-zip-compressed, application/octet-stream',
                self::headers($options),
            );

            return new MockResponse($zip);
        };
        $http = new MockHttpClient($answer);

        self::assertSame('FIT BYTES', $this->garmin($http)->originalFile(GarminActivityId::fromTrusted('123')));
    }

    private function garmin(MockHttpClient $http): HttpGarmin
    {
        $key = new ConnectionsGarminKey(new ConnectionsStandIn()->credential('garmin', [
            'kind' => 'fields',
            'fields' => ['key' => 'the-key'],
            'expiresAt' => '2027-12-10T00:00:00.000Z',
        ])->client());

        return new HttpGarmin($http, $key, new FrozenClock(), new NullLogger(), self::BASE);
    }

    /** @return array<string, mixed> */
    private static function item(int $id): array
    {
        return [
            'activityId' => $id,
            'activityName' => 'Ride ' . $id,
            'activityType' => ['typeId' => 2, 'typeKey' => 'cycling', 'parentTypeId' => 17],
            'startTimeGMT' => '2026-11-20 06:42:13',
            'duration' => 3725.4,
            'distance' => 41234.5,
            'elevationGain' => 512.0,
            'manualActivity' => false,
        ];
    }

    /**
     * @param array<mixed> $options a request's options, as MockHttpClient gives them
     * @return list<string> its headers, as "Name: value" lines
     */
    private static function headers(array $options): array
    {
        $headers = $options['headers'] ?? [];
        self::assertIsArray($headers);

        return array_values(array_filter($headers, is_string(...)));
    }

    private static function token(int $expires): string
    {
        $part = static fn (array $data): string => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

        return $part(['alg' => 'none']) . '.' . $part(['exp' => $expires, 'iat' => $expires - 86400]) . '.signature';
    }
}
