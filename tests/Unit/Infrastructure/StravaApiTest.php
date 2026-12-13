<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Activity;
use App\Domain\LocateOutcome;
use App\Domain\PushOutcome;
use App\Infrastructure\EncryptedTokens;
use App\Infrastructure\InMemorySettings;
use App\Infrastructure\StravaApi;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestActivity;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\parse_url;

/**
 * Strava's API as its reference describes it (https://developers.strava.com/docs/reference/), in
 * made-up answers: find the copy by start time, rename it, renew the token, connect, disconnect.
 */
final class StravaApiTest extends TestCase
{
    private const string BASE = 'https://strava.test';
    /** FrozenClock's now. */
    private const int NOW = 1797076800;

    /** @var list<string> */
    private array $requests = [];
    private InMemorySettings $settings;

    protected function setUp(): void
    {
        $this->settings = new InMemorySettings();
    }

    public function testRenamesTheCopyThatStartedAtTheSameTime(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $puts = [];
        $strava = $this->strava(function (string $method, string $url, array $options) use (&$puts): MockResponse {
            if ($method === 'GET') {
                self::assertSame('Bearer access-1', self::header($options, 'Authorization'));

                return new MockResponse(json_encode([
                    ['id' => 111, 'start_date' => '2026-12-01T07:58:30Z', 'name' => 'Another'],
                    ['id' => 222, 'start_date' => '2026-12-01T08:00:04Z', 'name' => 'Morning Ride'],
                ]));
            }
            $puts[] = [$url, json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true)];

            return new MockResponse('{}');
        });
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Gravel to the lake', description: 'Windy');

        self::assertSame(PushOutcome::Pushed, $strava->push($activity)->outcome);
        $start = 1796112000;
        self::assertSame([
            'GET /api/v3/athlete/activities after=' . ($start - 120) . '&before=' . ($start + 120) . '&per_page=10',
            'PUT /api/v3/activities/222 ',
        ], $this->requests);
        self::assertSame([[self::BASE . '/api/v3/activities/222', [
            'name' => 'Gravel to the lake',
            'description' => 'Windy',
        ]]], $puts);
    }

    public function testAnEmptyDescriptionLeavesStravasAlone(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $sent = null;
        $strava = $this->strava(function (string $method, string $url, array $options) use (&$sent): MockResponse {
            if ($method === 'GET') {
                return new MockResponse(json_encode([['id' => 5, 'start_date' => '2026-12-01T08:00:00Z']]));
            }
            $sent = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);

            return new MockResponse('{}');
        });

        $strava->push(self::ride('Ride'))->outcome;

        self::assertSame(['name' => 'Ride'], $sent);
    }

    public function testNoCopyWithin90SecondsIsNotThereYet(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (string $method): MockResponse => $method === 'GET'
            ? new MockResponse(json_encode([['id' => 7, 'start_date' => '2026-12-01T08:01:45Z']]))
            : self::fail('nothing is renamed'));

        self::assertSame(
            PushOutcome::NotThereYet,
            $strava->push(self::ride('Ride'))->outcome,
        );
    }

    public function testRenewsATokenAboutToRunOutAndKeepsTheNewRefreshToken(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 60);
        $strava = $this->strava(function (string $method, string $url, array $options): MockResponse {
            if (str_ends_with($url, '/oauth/token')) {
                self::assertIsString($options['body'] ?? null);
                parse_str($options['body'], $form);
                self::assertSame('refresh_token', $form['grant_type'] ?? null);
                self::assertSame('refresh-1', $form['refresh_token'] ?? null);

                return new MockResponse(json_encode([
                    'access_token' => 'access-2',
                    'refresh_token' => 'refresh-2',
                    'expires_at' => self::NOW + 21600,
                ]));
            }
            self::assertSame('Bearer access-2', self::header($options, 'Authorization'));

            return new MockResponse($method === 'GET'
                ? json_encode([['id' => 9, 'start_date' => '2026-12-01T08:00:00Z']])
                : '{}');
        });

        self::assertSame(PushOutcome::Pushed, $strava->push(self::ride('Ride'))->outcome);
        self::assertSame(
            ['access' => 'access-2', 'refresh' => 'refresh-2', 'expiresAt' => self::NOW + 21600],
            $this->tokens()->get(),
        );
    }

    public function testARefusedRenewalMeansNotConnected(): void
    {
        $this->connectedWith(expiresAt: self::NOW - 10);
        $strava = $this->strava(static fn (): MockResponse => new MockResponse('{}', ['http_code' => 400]));

        self::assertSame(PushOutcome::NotConnected, $strava->push(self::ride('R'))->outcome);
    }

    public function testLocateFindsTheCopyWithoutRenamingIt(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (string $method): MockResponse => $method === 'GET'
            ? new MockResponse(json_encode([
                ['id' => 6, 'start_date' => '2026-12-01T07:59:00Z'],
                ['id' => 7, 'start_date' => '2026-12-01T08:00:20Z'],
            ]))
            : self::fail('nothing is renamed'));

        $result = $strava->locate(self::ride('Ride'));

        self::assertSame(LocateOutcome::Found, $result->outcome);
        self::assertSame('7', $result->externalId);
    }

    public function testLocateWithNoCopyWithin90SecondsFindsNothing(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (string $method): MockResponse => $method === 'GET'
            ? new MockResponse(json_encode([['id' => 7, 'start_date' => '2026-12-01T08:01:45Z']]))
            : self::fail('nothing is renamed'));

        self::assertSame(LocateOutcome::NotFound, $strava->locate(self::ride('Ride'))->outcome);
    }

    public function testLocateOverTheRateLimitFails(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (): MockResponse => new MockResponse('{}', ['http_code' => 429]));

        self::assertSame(LocateOutcome::Failed, $strava->locate(self::ride('Ride'))->outcome);
    }

    public function testLocateWithoutAConnectionAsksNothing(): void
    {
        $strava = $this->strava(static fn (): MockResponse => self::fail('no request'));

        self::assertSame(LocateOutcome::NotConnected, $strava->locate(self::ride('R'))->outcome);
    }

    public function testWithoutAConnectionNothingIsSent(): void
    {
        $strava = $this->strava(static fn (): MockResponse => self::fail('no request'));

        self::assertFalse($strava->connected());
        self::assertSame(PushOutcome::NotConnected, $strava->push(self::ride('R'))->outcome);
    }

    public function testGivesBackTheIdOfTheCopyItFound(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (string $method): MockResponse => $method === 'GET'
            ? new MockResponse(json_encode([['id' => 222, 'start_date' => '2026-12-01T08:00:04Z']]))
            : new MockResponse('{}'));

        $result = $strava->push(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride'));

        self::assertSame(PushOutcome::Pushed, $result->outcome);
        self::assertSame('222', $result->externalId);
    }

    public function testRenamesAKnownCopyWithoutSearching(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (): MockResponse => new MockResponse('{}'));

        $result = $strava->push(self::ride('Ride'), '987');

        self::assertSame(PushOutcome::Pushed, $result->outcome);
        self::assertSame('987', $result->externalId);
        self::assertSame(['PUT /api/v3/activities/987 '], $this->requests);
    }

    public function testSearchesAgainWhenTheKnownCopyIsGone(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (string $method, string $url): MockResponse => match (true) {
            str_ends_with($url, '/activities/987') => new MockResponse('{}', ['http_code' => 404]),
            $method === 'GET' => new MockResponse(json_encode([['id' => 333, 'start_date' => '2026-12-01T08:00:00Z']])),
            default => new MockResponse('{}'),
        });

        $result = $strava->push(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride'), '987');

        self::assertSame(PushOutcome::Pushed, $result->outcome);
        self::assertSame('333', $result->externalId);
        self::assertCount(3, $this->requests);
    }

    public function testAFailingStravaIsTriedAgainLater(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (): MockResponse => new MockResponse('', ['http_code' => 503]));

        self::assertSame(PushOutcome::Failed, $strava->push(self::ride('R'))->outcome);
    }

    public function testWithoutItsApiClientItIsNotConfigured(): void
    {
        $strava = new StravaApi(
            new MockHttpClient(),
            $this->tokens(),
            new FrozenClock(),
            new NullLogger(),
            '',
            '',
            self::BASE,
        );

        self::assertFalse($strava->configured());
        self::assertNull($strava->authorizeUrl('http://localhost/strava-callback', 'state'));
    }

    public function testTheAuthorizationAsksForReadingAllAndWriting(): void
    {
        $url = $this->strava(static fn (): MockResponse => new MockResponse())
            ->authorizeUrl('http://localhost/strava-callback', 'the-state');
        self::assertIsString($url);
        $query = parse_url($url, PHP_URL_QUERY);
        parse_str(is_string($query) ? $query : '', $params);

        self::assertStringStartsWith(self::BASE . '/oauth/authorize?', $url);
        self::assertSame([
            'client_id' => 'client',
            'redirect_uri' => 'http://localhost/strava-callback',
            'response_type' => 'code',
            'approval_prompt' => 'force',
            'scope' => 'activity:read_all,activity:write',
            'state' => 'the-state',
        ], $params);
    }

    public function testConnectingKeepsTheTokensEncrypted(): void
    {
        $strava = $this->strava(function (string $method, string $url, array $options): MockResponse {
            self::assertIsString($options['body'] ?? null);
            parse_str($options['body'], $form);
            self::assertSame(
                [
                    'client_id' => 'client',
                    'client_secret' => 'secret',
                    'code' => 'the-code',
                    'grant_type' => 'authorization_code',
                ],
                $form,
            );

            return new MockResponse(json_encode([
                'access_token' => 'a',
                'refresh_token' => 'r',
                'expires_at' => self::NOW + 21600,
            ]));
        });

        self::assertNull($strava->connect('the-code', 'http://localhost/strava-callback'));
        self::assertTrue($strava->connected());
        self::assertStringNotContainsString('"r"', (string) $this->settings->get('strava.tokens'));
    }

    public function testARefusedCodeSaysSo(): void
    {
        $strava = $this->strava(static fn (): MockResponse => new MockResponse('{}', ['http_code' => 400]));

        self::assertSame('Strava refused the code (400).', $strava->connect('bad', 'http://localhost/x'));
        self::assertFalse($strava->connected());
    }

    public function testDisconnectingDeauthorizesAndForgets(): void
    {
        $this->connectedWith(expiresAt: self::NOW + 3600);
        $strava = $this->strava(static fn (): MockResponse => new MockResponse('{}'));

        $strava->disconnect();

        self::assertSame(['POST /oauth/deauthorize '], $this->requests);
        self::assertFalse($strava->connected());
    }

    /** @param callable(string, string, array<mixed>): MockResponse $answer */
    private function strava(callable $answer): StravaApi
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

        return new StravaApi(
            new MockHttpClient($record),
            $this->tokens(),
            new FrozenClock(),
            new NullLogger(),
            'client',
            'secret',
            self::BASE,
        );
    }

    private function tokens(): EncryptedTokens
    {
        return new EncryptedTokens($this->settings, 'app-secret', 'strava');
    }

    private function connectedWith(int $expiresAt): void
    {
        $this->tokens()->set(['access' => 'access-1', 'refresh' => 'refresh-1', 'expiresAt' => $expiresAt]);
    }

    /** @param array<mixed> $options */
    private static function header(array $options, string $name): ?string
    {
        $headers = $options['headers'] ?? [];
        self::assertIsArray($headers);
        foreach ($headers as $header) {
            if (is_string($header) && str_starts_with(strtolower($header), strtolower($name) . ': ')) {
                return substr($header, strlen($name) + 2);
            }
        }

        return null;
    }

    private static function ride(string $name): Activity
    {
        return TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', $name);
    }
}
