<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\LocateOutcome;
use App\Domain\LocateResult;
use App\Domain\PushOutcome;
use App\Domain\PushResult;
use App\Domain\SearchedCopies;
use App\Domain\TitleTargetAccount;
use DateTimeImmutable;
use Exception;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use Psr\Log\LoggerInterface;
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
 * - **Renaming:** `PUT /api/v3/activities/{id}` with `name`, and `description` when the activity
 *   sends it (Activity::sendsDescription: it has text, or the owner cleared it in Garmin Connect,
 *   which empties Strava's too); any other empty one in the hub leaves Strava's alone.
 * - **Tokens:** from personal-hub's connections service (`public/connections.yaml`: scopes
 *   `activity:read_all`, to find "Only Me" activities too, and `activity:write`); it refreshes
 *   them. A 401 asks connections anew next time.
 */
final readonly class StravaApi implements SearchedCopies, TitleTargetAccount
{
    private const int WINDOW_SECONDS = 120;
    private const int MATCH_SECONDS = 90;

    private string $baseUrl;

    public function __construct(
        private HttpClientInterface $http,
        private ConnectionTokens $tokens,
        private LoggerInterface $logger,
        string $baseUrl,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function name(): string
    {
        return 'strava';
    }

    public function connected(): bool
    {
        return $this->tokens->available('strava');
    }

    /** Garmin uploads every activity to Strava. */
    public function takes(Activity $activity): bool
    {
        return true;
    }

    public function push(Activity $activity, ?string $knownId = null): PushResult
    {
        try {
            $token = $this->tokens->accessToken('strava');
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
        } catch (ExceptionInterface | ConnectionsUnavailable $e) {
            $this->logger->warning('Strava did not answer: {error}', ['error' => $e->getMessage()]);

            return new PushResult(PushOutcome::Failed);
        }
    }

    public function locate(Activity $activity): LocateResult
    {
        try {
            $token = $this->tokens->accessToken('strava');
            if ($token === null) {
                return new LocateResult(LocateOutcome::NotConnected);
            }
            $id = $this->find($token, $activity->startedAt);

            return $id === null
                ? new LocateResult(LocateOutcome::NotFound)
                : new LocateResult(LocateOutcome::Found, $id);
        } catch (ExceptionInterface | ConnectionsUnavailable $e) {
            $this->logger->warning('Strava did not answer: {error}', ['error' => $e->getMessage()]);

            return new LocateResult(LocateOutcome::Failed);
        }
    }

    /** Sets the name (and the description, when the activity sends it) on Strava's copy; the status. */
    private function rename(string $token, string $id, Activity $activity): int
    {
        $fields = ['name' => $activity->name->asString()];
        if ($activity->sendsDescription()) {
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

        if ($status === 401) {
            $this->tokens->refused('strava');
        }

        return new PushResult($status === 401 ? PushOutcome::NotConnected : PushOutcome::Failed);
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
}
