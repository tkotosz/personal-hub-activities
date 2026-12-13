<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\LocateOutcome;
use App\Domain\LocateResult;
use App\Domain\PushOutcome;
use App\Domain\PushResult;
use App\Domain\TitleTarget;
use App\Domain\TitleTargetAccount;
use DateTimeImmutable;
use Exception;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Strava as a title target (https://developers.strava.com/docs/reference/, read 2026-12-12): the
 * hub's name and description of an activity are set on Strava's copy, which Garmin uploaded
 * there by itself.
 *
 * - **Finding the copy:** the athlete's activities (`GET /api/v3/athlete/activities`) in a window
 *   of two minutes either side of the start; the one starting within 90 s of it, the closest. Its
 *   id is given back and kept by the hub as a reference (a link to the owner's activity; the
 *   owner's decision, 2026-12-13), so the next rename needs no search; a known id that Strava no
 *   longer has (404) is searched for again. Nothing else from Strava is kept or read into the hub.
 * - **Links:** the same search without a rename (locate), for activities whose copy the hub does
 *   not know yet (FindLinks, a few an hour, well under Strava's read limits).
 * - **Renaming:** `PUT /api/v3/activities/{id}` with `name`, and `description` when the hub's is
 *   not empty (an empty one in the hub leaves Strava's alone).
 * - **Tokens:** OAuth (https://developers.strava.com/docs/authentication/): access tokens last six
 *   hours and are renewed with the refresh token, which may change on every renewal; scopes
 *   `activity:read_all` (to find "Only Me" activities too) and `activity:write`. Connected once
 *   with `bin/console strava:connect` (Strava always accepts a localhost redirect, so the app's
 *   callback domain stays the Wornways one), the tokens kept encrypted.
 */
final readonly class StravaApi implements TitleTarget, TitleTargetAccount
{
    public const string SCOPE = 'activity:read_all,activity:write';
    private const int WINDOW_SECONDS = 120;
    private const int MATCH_SECONDS = 90;
    /** Renew the access token when it has less than this left. */
    private const int TOKEN_MARGIN_SECONDS = 300;

    private string $baseUrl;

    public function __construct(
        private HttpClientInterface $http,
        private EncryptedTokens $tokens,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private string $clientId,
        #[SensitiveParameter] private string $clientSecret,
        string $baseUrl,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function name(): string
    {
        return 'strava';
    }

    public function configured(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '';
    }

    public function connected(): bool
    {
        return $this->tokens->get() !== null;
    }

    public function authorizeUrl(string $redirectUri, string $state): ?string
    {
        if (!$this->configured()) {
            return null;
        }

        return $this->baseUrl . '/oauth/authorize?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'approval_prompt' => 'force',
            'scope' => self::SCOPE,
            'state' => $state,
        ]);
    }

    public function connect(string $code, string $redirectUri): ?string
    {
        try {
            $answer = $this->http->request('POST', $this->baseUrl . '/oauth/token', ['body' => [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'code' => $code,
                'grant_type' => 'authorization_code',
            ]]);
            if ($answer->getStatusCode() !== 200) {
                return sprintf('Strava refused the code (%d).', $answer->getStatusCode());
            }
            $tokens = self::tokensFrom($answer->toArray(false));
        } catch (ExceptionInterface $e) {
            return 'Strava did not answer: ' . $e->getMessage();
        }
        if ($tokens === null) {
            return 'Strava answered without tokens.';
        }
        $this->tokens->set($tokens);

        return null;
    }

    public function disconnect(): void
    {
        $tokens = $this->tokens->get();
        if ($tokens !== null && is_string($tokens['access'] ?? null)) {
            try {
                $this->http->request('POST', $this->baseUrl . '/oauth/deauthorize', [
                    'body' => ['access_token' => $tokens['access']],
                ])->getStatusCode();
            } catch (ExceptionInterface $e) {
                $this->logger->warning(
                    'Strava did not answer the deauthorization: {error}',
                    ['error' => $e->getMessage()],
                );
            }
        }
        $this->tokens->forget();
    }

    public function push(Activity $activity, ?string $knownId = null): PushResult
    {
        if (!$this->configured() || !$this->connected()) {
            return new PushResult(PushOutcome::NotConnected);
        }
        try {
            $token = $this->accessToken();
            if ($token === null) {
                return new PushResult(PushOutcome::NotConnected);
            }
            if ($knownId !== null) {
                $status = $this->rename($token, $knownId, $activity);
                if ($status !== 404) {
                    return $this->result($status, $knownId, $activity);
                }
                // Strava no longer has that id (deleted, uploaded again): find the copy anew.
            }
            $id = $this->find($token, $activity->startedAt);
            if ($id === null) {
                return new PushResult(PushOutcome::NotThereYet);
            }

            return $this->result($this->rename($token, $id, $activity), $id, $activity);
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Strava did not answer: {error}', ['error' => $e->getMessage()]);

            return new PushResult(PushOutcome::Failed);
        }
    }

    public function locate(Activity $activity): LocateResult
    {
        if (!$this->configured() || !$this->connected()) {
            return new LocateResult(LocateOutcome::NotConnected);
        }
        try {
            $token = $this->accessToken();
            if ($token === null) {
                return new LocateResult(LocateOutcome::NotConnected);
            }
            $id = $this->find($token, $activity->startedAt);

            return $id === null
                ? new LocateResult(LocateOutcome::NotFound)
                : new LocateResult(LocateOutcome::Found, $id);
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Strava did not answer: {error}', ['error' => $e->getMessage()]);

            return new LocateResult(LocateOutcome::Failed);
        }
    }

    /** Sets the name (and the description, unless the hub's is empty) on Strava's copy; the status. */
    private function rename(string $token, string $id, Activity $activity): int
    {
        $fields = ['name' => $activity->name->asString()];
        if ($activity->description->asString() !== '') {
            $fields['description'] = $activity->description->asString();
        }

        return $this->http->request('PUT', $this->baseUrl . '/api/v3/activities/' . rawurlencode($id), [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => $fields,
        ])->getStatusCode();
    }

    private function result(int $status, string $id, Activity $activity): PushResult
    {
        if ($status === 200) {
            return new PushResult(PushOutcome::Pushed, $id);
        }
        $this->logger->warning('Strava refused the rename of activity {id} ({status}).', [
            'id' => $activity->id->asString(),
            'status' => $status,
        ]);

        return new PushResult($status === 401 ? PushOutcome::NotConnected : PushOutcome::Failed);
    }

    /** The access token, renewed first when it is about to run out; null when Strava refuses. */
    private function accessToken(): ?string
    {
        $tokens = $this->tokens->get();
        if ($tokens === null || !is_string($tokens['access'] ?? null) || !is_string($tokens['refresh'] ?? null)) {
            return null;
        }
        $expiresAt = is_int($tokens['expiresAt'] ?? null) ? $tokens['expiresAt'] : 0;
        if ($expiresAt - $this->clock->now()->getTimestamp() > self::TOKEN_MARGIN_SECONDS) {
            return $tokens['access'];
        }
        $answer = $this->http->request('POST', $this->baseUrl . '/oauth/token', ['body' => [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh'],
        ]]);
        if ($answer->getStatusCode() !== 200) {
            $this->logger->warning('Strava refused to renew the token ({status}): connect again.', [
                'status' => $answer->getStatusCode(),
            ]);

            return null;
        }
        $renewed = self::tokensFrom($answer->toArray(false));
        if ($renewed === null) {
            return null;
        }
        $this->tokens->set($renewed);

        return $renewed['access'];
    }

    /** The id of Strava's copy of the activity that started at $start, or null. */
    private function find(string $token, DateTimeImmutable $start): ?string
    {
        $at = $start->getTimestamp();
        $answer = $this->http->request('GET', $this->baseUrl . '/api/v3/athlete/activities', [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'query' => [
                'after' => $at - self::WINDOW_SECONDS,
                'before' => $at + self::WINDOW_SECONDS,
                'per_page' => 10,
            ],
        ]);
        $items = $answer->toArray();
        $best = null;
        $bestGap = self::MATCH_SECONDS + 1;
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['start_date'] ?? null) || !is_int($item['id'] ?? null)) {
                continue;
            }
            try {
                $gap = abs((new DateTimeImmutable($item['start_date']))->getTimestamp() - $at);
            } catch (Exception) {
                continue;
            }
            if ($gap < $bestGap) {
                [$best, $bestGap] = [(string) $item['id'], $gap];
            }
        }

        return $best;
    }

    /**
     * @param array<mixed> $answer
     * @return ?array{access: string, refresh: string, expiresAt: int}
     */
    private static function tokensFrom(array $answer): ?array
    {
        $access = $answer['access_token'] ?? null;
        $refresh = $answer['refresh_token'] ?? null;
        $expiresAt = $answer['expires_at'] ?? null;
        if (!is_string($access) || !is_string($refresh) || !is_int($expiresAt)) {
            return null;
        }

        return ['access' => $access, 'refresh' => $refresh, 'expiresAt' => $expiresAt];
    }
}
