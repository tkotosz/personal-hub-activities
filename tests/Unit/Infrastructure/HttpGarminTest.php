<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\GarminActivityId;
use App\Domain\GarminUnavailable;
use App\Infrastructure\EncryptedGarminKey;
use App\Infrastructure\HttpGarmin;
use App\Infrastructure\InMemorySettings;
use App\Tests\Fakes\FrozenClock;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use ZipArchive;

/** The Personal API as Garmin's own client uses it (answers recorded in the spike, no real data). */
final class HttpGarminTest extends TestCase
{
    private const string BASE = 'https://garmin.test';

    public function testExchangesTheKeyOnceAndReadsEveryPage(): void
    {
        $requests = [];
        $page = static fn (int $from, int $count): string => (string) json_encode(array_map(
            static fn (int $i): array => self::item(1000 + $i),
            range($from, $from + $count - 1),
        ));
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests, $page): MockResponse {
            $requests[] = $method . ' ' . parse_url($url, PHP_URL_PATH) . ' ' . (parse_url($url, PHP_URL_QUERY) ?? '');
            if (str_contains($url, '/token')) {
                self::assertContains('Authorization: ApiKey the-key', $options['headers']);

                return new MockResponse(self::token(time() + 86400));
            }
            self::assertContains('Authorization: Bearer ' . self::token(time() + 86400), $options['headers']);

            return new MockResponse(str_contains($url, 'start=0') ? $page(0, 100) : $page(100, 3));
        });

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
        $http = new MockHttpClient([new MockResponse(self::token(time() + 86400)), new MockResponse((string) json_encode($items))]);

        $ids = array_map(
            static fn ($a): string => $a->id->asString(),
            iterator_to_array($this->garmin($http)->activities(), false),
        );

        self::assertSame(['1', '3'], $ids);
    }

    public function testWithoutAKeyGarminIsUnavailable(): void
    {
        $garmin = new HttpGarmin(new MockHttpClient(), new EncryptedGarminKey(new InMemorySettings(), 'secret'), new FrozenClock(), new NullLogger(), self::BASE);
        $this->expectException(GarminUnavailable::class);
        iterator_to_array($garmin->activities());
    }

    public function testARefusedKeyIsSaidPlainly(): void
    {
        $this->expectExceptionMessage('Garmin refused the Personal API key (401)');
        iterator_to_array($this->garmin(new MockHttpClient(new MockResponse('', ['http_code' => 401])))->activities());
    }

    public function testTheOriginalFileIsTheFitInsideTheZip(): void
    {
        $zip = self::zip(['123_ACTIVITY.fit' => 'FIT BYTES']);
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($zip): MockResponse {
            if (str_contains($url, '/token')) {
                return new MockResponse(self::token(time() + 86400));
            }
            self::assertStringContainsString('/download-service/files/activity/123', $url);
            self::assertContains('Accept: application/zip, application/x-zip-compressed, application/octet-stream', $options['headers']);

            return new MockResponse($zip);
        });

        self::assertSame('FIT BYTES', $this->garmin($http)->originalFile(GarminActivityId::fromTrusted('123')));
    }

    private function garmin(MockHttpClient $http): HttpGarmin
    {
        $key = new EncryptedGarminKey(new InMemorySettings(), 'secret');
        $key->set('the-key', null);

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

    private static function token(int $expires): string
    {
        $part = static fn (array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');

        return $part(['alg' => 'none']) . '.' . $part(['exp' => $expires, 'iat' => $expires - 86400]) . '.signature';
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
