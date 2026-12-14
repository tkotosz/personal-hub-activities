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
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Ride with GPS as a title target (https://ridewithgps.com/api/v1/doc/endpoints/trips.md and
 * https://ridewithgps.com/api/v1/doc/authentication.md, read 2026-12-12): the hub's name and
 * description of an activity are set on the trip Garmin synced there.
 *
 * - **Finding the trip:** `GET /api/v1/trips.json` (200 a page) for the trip whose `departed_at` is
 *   within 90 s of the start, the closest. The list has no date filter and its order is not
 *   documented; it is read page by page, and reading stops after a page whose trips all departed
 *   more than a day before the start (the list comes newest first in practice), or after
 *   10 pages. The trip's id is given back and kept by the hub, so the next rename needs no
 *   search; a known id Ride with GPS no longer has (404) is searched for again.
 * - **Renaming:** `PUT /api/v1/trips/{id}.json` with `{"trip": {"name", "description"}}`; only the
 *   fields sent change, and the description is sent only when the hub's is not empty.
 * - **Pace:** at most one request a second (RequestPacer), so hundreds of names owed after an import
 *   reach Ride with GPS steadily; its API terms ask clients not to disrupt the service.
 * - **What goes there:** Garmin uploads every activity to Ride with GPS except virtual rides
 *   (`virtual_ride`, checked against the owner's account on 2026-12-14): those are never owed a
 *   push there nor looked up.
 * - **Tokens:** from personal-hub's connections service (`public/connections.yaml`); Ride with
 *   GPS's access token does not expire. A 401 asks connections anew next time.
 */
final readonly class RideWithGpsApi implements TitleTarget, TitleTargetAccount
{
    /** The one sport Garmin does not upload to Ride with GPS. */
    public const string NOT_UPLOADED_SPORT = 'virtual_ride';
    private const int MATCH_SECONDS = 90;
    private const int PAGE_SIZE = 200;
    private const int MAX_PAGES = 10;

    private string $baseUrl;

    public function __construct(
        private HttpClientInterface $http,
        private ConnectionTokens $tokens,
        private LoggerInterface $logger,
        string $baseUrl,
        private RequestPacer $pacer,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function name(): string
    {
        return 'ridewithgps';
    }

    public function connected(): bool
    {
        return $this->tokens->available('ride-with-gps');
    }

    public function takes(Activity $activity): bool
    {
        return $activity->sport->asString() !== self::NOT_UPLOADED_SPORT;
    }

    public function push(Activity $activity, ?string $knownId = null): PushResult
    {
        try {
            $token = $this->token();
            if ($token === null) {
                return new PushResult(PushOutcome::NotConnected);
            }
            if ($knownId !== null) {
                $status = $this->rename($token, $knownId, $activity);
                if ($status !== 404) {
                    return $this->result($status, $knownId, $activity);
                }
                // Ride with GPS no longer has that trip: find it anew.
            }
            $id = $this->find($token, $activity->startedAt);
            if ($id === null) {
                return new PushResult(PushOutcome::NotThereYet);
            }

            return $this->result($this->rename($token, $id, $activity), $id, $activity);
        } catch (ExceptionInterface | ConnectionsUnavailable $e) {
            $this->logger->warning('Ride with GPS did not answer: {error}', ['error' => $e->getMessage()]);

            return new PushResult(PushOutcome::Failed);
        }
    }

    public function locate(Activity $activity): LocateResult
    {
        try {
            $token = $this->token();
            if ($token === null) {
                return new LocateResult(LocateOutcome::NotConnected);
            }
            $id = $this->find($token, $activity->startedAt);

            return $id === null
                ? new LocateResult(LocateOutcome::NotFound)
                : new LocateResult(LocateOutcome::Found, $id);
        } catch (ExceptionInterface | ConnectionsUnavailable $e) {
            $this->logger->warning('Ride with GPS did not answer: {error}', ['error' => $e->getMessage()]);

            return new LocateResult(LocateOutcome::Failed);
        }
    }

    /** Sets the name (and the description, unless the hub's is empty) on the trip; the status. */
    private function rename(string $token, string $id, Activity $activity): int
    {
        $fields = ['name' => $activity->name->asString()];
        if ($activity->description->asString() !== '') {
            $fields['description'] = $activity->description->asString();
        }
        $this->pacer->wait();

        return $this->http->request('PUT', $this->baseUrl . '/api/v1/trips/' . rawurlencode($id) . '.json', [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
            'json' => ['trip' => $fields],
        ])->getStatusCode();
    }

    private function result(int $status, string $id, Activity $activity): PushResult
    {
        if ($status === 200) {
            return new PushResult(PushOutcome::Pushed, $id);
        }
        $this->logger->warning('Ride with GPS refused the rename of activity {id} ({status}).', [
            'id' => $activity->id->asString(),
            'status' => $status,
        ]);

        if ($status === 401) {
            $this->tokens->refused('ride-with-gps');
        }

        return new PushResult($status === 401 ? PushOutcome::NotConnected : PushOutcome::Failed);
    }

    /** @throws ConnectionsUnavailable */
    private function token(): ?string
    {
        return $this->tokens->accessToken('ride-with-gps');
    }

    /** The id of the trip that departed at $start, or null. */
    private function find(string $token, DateTimeImmutable $start): ?string
    {
        $at = $start->getTimestamp();
        $best = null;
        $bestGap = self::MATCH_SECONDS + 1;
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $this->pacer->wait();
            $trips = $this->http->request('GET', $this->baseUrl . '/api/v1/trips.json', [
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
                'query' => ['page' => $page, 'page_size' => self::PAGE_SIZE],
            ])->toArray()['trips'] ?? [];
            if (!is_array($trips) || $trips === []) {
                break;
            }
            $allOlder = true;
            foreach ($trips as $trip) {
                $departed = is_array($trip) ? self::departure($trip) : null;
                if ($departed === null || !is_int($trip['id'] ?? null)) {
                    $allOlder = false;
                    continue;
                }
                $gap = abs($departed - $at);
                if ($gap < $bestGap) {
                    [$best, $bestGap] = [(string) $trip['id'], $gap];
                }
                $allOlder = $allOlder && $departed < $at - 86400;
            }
            if ($best !== null || $allOlder || count($trips) < self::PAGE_SIZE) {
                break;
            }
        }

        return $best;
    }

    /** @param array<mixed> $trip */
    private static function departure(array $trip): ?int
    {
        if (!is_string($trip['departed_at'] ?? null)) {
            return null;
        }
        try {
            return (new DateTimeImmutable($trip['departed_at']))->getTimestamp();
        } catch (Exception) {
            return null;
        }
    }
}
