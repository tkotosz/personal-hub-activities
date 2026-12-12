<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\FilesChoice;
use App\Infrastructure\FilesServiceFileReferences;
use App\Infrastructure\NoFileReferences;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** A file's files id comes from files' `HEAD /files/<path>` (header `X-File-Id`, its contract). */
final class FilesServiceFileReferencesTest extends TestCase
{
    public function testAsksFilesOnceAPath(): void
    {
        $asked = [];
        $answer = static function (string $method, string $url, array $options) use (&$asked): MockResponse {
            $asked[] = $method . ' ' . $url;
            $headers = $options['headers'] ?? [];
            self::assertIsArray($headers);
            self::assertContains('Authorization: Bearer activities.token', $headers);

            return new MockResponse('', ['response_headers' => ['X-File-Id' => '01a2-file']]);
        };
        $http = new MockHttpClient($answer);
        $references = new FilesServiceFileReferences($http, new NullLogger(), 'http://files:8080', 'activities.token');

        self::assertSame('01a2-file', $references->idOf('activities/2026/a b.fit'));
        self::assertSame('01a2-file', $references->idOf('activities/2026/a b.fit'));
        self::assertSame(['HEAD http://files:8080/files/activities/2026/a%20b.fit'], $asked);
    }

    public function testAMissingFileHasNoId(): void
    {
        $http = new MockHttpClient(new MockResponse('', ['http_code' => 404]));

        $references = new FilesServiceFileReferences($http, new NullLogger(), 'http://files:8080', 't');

        self::assertNull($references->idOf('activities/x.fit'));
    }

    public function testTheFilesAreTheHubsOnlyWhenFilesUrlIsSet(): void
    {
        $asked = [];
        $files = new MockHttpClient(static function (string $method, string $url) use (&$asked): MockResponse {
            $asked[] = $method . ' ' . $url;

            return new MockResponse('', ['http_code' => 404]);
        });
        $local = new FilesChoice(new MockHttpClient(), new NullLogger(), '', '', sys_get_temp_dir());
        $hub = new FilesChoice($files, new NullLogger(), 'http://files:8080', 't', sys_get_temp_dir());

        self::assertInstanceOf(NoFileReferences::class, $local->references());
        self::assertInstanceOf(FilesServiceFileReferences::class, $hub->references());
        self::assertFalse($hub->filesystem()->fileExists('activities/2026/none.fit'));
        self::assertSame(['HEAD http://files:8080/files/activities/2026/none.fit'], $asked);
    }
}
