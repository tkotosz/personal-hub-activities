<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activity;
use App\Domain\CopyListing;
use App\Domain\ListedCopies;
use App\Domain\ListedCopy;
use App\Domain\PushOutcome;
use App\Domain\PushResult;
use App\Domain\TitleTargetAccount;
use DateTimeImmutable;
use Exception;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Ride with GPS as a title target (https://ridewithgps.com/api/v1/doc/endpoints/trips.md and
 * https://ridewithgps.com/api/v1/doc/authentication.md, read 2026-12-14): the hub's name and
 * description of an activity are set on the trip Garmin synced there.
 *
 * - **The trips:** `GET /api/v1/trips.json`, 200 a page, read to the last page
 *   (`meta.pagination.page_count`, or a page shorter than 200). The list has no date filter and no
 *   documented order (it comes roughly in creation order), so it is read whole, and the hub matches
 *   it to its activities by start time (MatchCopies). Only a whole list counts: a failed page, an
 *   answer that is not a trip list, or more than 50 pages makes the read fail. Each trip's id and
 *   `departed_at` are held in memory for the match; the hub keeps only the ids it links.
 * - **Renaming:** by the trip's id only, `PUT /api/v1/trips/{id}.json` with
 *   `{"trip": {"name", "description"}}`; only the fields sent change, and the description is sent
 *   only when the activity sends it (Activity::sendsDescription: text, or cleared in Garmin).
 *   With no id linked yet, nothing is sent: the match links the trip and owes the name anew. A
 *   404 means the trip is gone there.
 * - **What goes there:** Garmin uploads every activity to Ride with GPS except virtual rides
 *   (`virtual_ride`, checked against the owner's account on 2026-12-14): those are never owed a
 *   push there nor matched.
 * - **Pace:** at most one request a second (RequestPacer), so hundreds of names owed after an import
 *   reach Ride with GPS steadily; its API terms ask clients not to disrupt the service.
 * - **Tokens:** from personal-hub's connections service (`public/connections.yaml`); Ride with
 *   GPS's access token does not expire. A 401 asks connections anew next time.
 */
final readonly class RideWithGpsApi implements ListedCopies, TitleTargetAccount
{
    /** The one sport Garmin does not upload to Ride with GPS. */
    public const string NOT_UPLOADED_SPORT = 'virtual_ride';
    private const int PAGE_SIZE = 200;
    /** 10,000 trips: a list longer than that is not read (logged), rather than read for minutes. */
    private const int MAX_PAGES = 50;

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

    public function push(Activity $activity, ?string $description, ?string $knownId = null): PushResult
    {
        if ($knownId === null) {
            // Not linked yet: the match links the trip and owes the name anew.
            return new PushResult(PushOutcome::NotThereYet);
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return new PushResult(PushOutcome::NotConnected);
            }

            return $this->result(
                $this->rename($token, $knownId, $activity, $description),
                $knownId,
                $activity,
            );
        } catch (ExceptionInterface | ConnectionsUnavailable $e) {
            $this->logger->warning('Ride with GPS did not answer: {error}', ['error' => $e->getMessage()]);

            return new PushResult(PushOutcome::Failed);
        }
    }

    public function copies(): CopyListing
    {
        try {
            $token = $this->token();
            if ($token === null) {
                return CopyListing::notConnected();
            }

            return $this->readAll($token);
        } catch (ExceptionInterface | ConnectionsUnavailable $e) {
            $this->logger->warning('Ride with GPS did not answer: {error}', ['error' => $e->getMessage()]);

            return CopyListing::failed();
        }
    }

    /**
     * Every trip, page by page to the last one; failed unless the list was read whole.
     *
     * @throws ExceptionInterface
     */
    private function readAll(string $token): CopyListing
    {
        /** @var array<string, ListedCopy> $copies trip id => copy (a trip that moved to the next page
         * while reading is listed once) */
        $copies = [];
        for ($page = 1;; $page++) {
            if ($page > self::MAX_PAGES) {
                $this->logger->warning('Ride with GPS lists more than {pages} pages of trips: not read.', [
                    'pages' => self::MAX_PAGES,
                ]);

                return CopyListing::failed();
            }
            $this->pacer->wait();
            $response = $this->http->request('GET', $this->baseUrl . '/api/v1/trips.json', [
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
                'query' => ['page' => $page, 'page_size' => self::PAGE_SIZE],
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                $this->logger->warning('Ride with GPS refused the trip list ({status}).', ['status' => $status]);
                if ($status === 401) {
                    $this->tokens->refused('ride-with-gps');

                    return CopyListing::notConnected();
                }

                return CopyListing::failed();
            }
            $answer = $response->toArray();
            $trips = $answer['trips'] ?? null;
            if (!is_array($trips)) {
                $this->logger->warning('Ride with GPS answered page {page} of the trips without a trip list.', [
                    'page' => $page,
                ]);

                return CopyListing::failed();
            }
            foreach ($trips as $trip) {
                $copy = is_array($trip) ? self::copy($trip) : null;
                if ($copy !== null) {
                    $copies[$copy->externalId] = $copy;
                }
            }
            if (count($trips) < self::PAGE_SIZE || $page >= self::pageCount($answer)) {
                return CopyListing::complete(array_values($copies));
            }
        }
    }

    /** Sets the name (and the description, when there is one to send) on the trip; the status. */
    private function rename(string $token, string $id, Activity $activity, ?string $description): int
    {
        $fields = ['name' => $activity->name->asString()];
        if ($description !== null) {
            $fields['description'] = $description;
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
        if ($status === 404) {
            return new PushResult(PushOutcome::Gone);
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

    /**
     * The number of pages the answer says the list has; when it does not say, the page size
     * decides (a short page is the last).
     *
     * @param array<mixed> $answer
     */
    private static function pageCount(array $answer): int
    {
        $meta = $answer['meta'] ?? null;
        $pagination = is_array($meta) ? ($meta['pagination'] ?? null) : null;
        $count = is_array($pagination) ? ($pagination['page_count'] ?? null) : null;

        return is_int($count) ? $count : PHP_INT_MAX;
    }

    /**
     * The trip as a copy to match, or null for one without an id or a start time (it cannot be
     * matched).
     *
     * @param array<mixed> $trip
     */
    private static function copy(array $trip): ?ListedCopy
    {
        if (!is_int($trip['id'] ?? null) || !is_string($trip['departed_at'] ?? null)) {
            return null;
        }
        try {
            return new ListedCopy((string) $trip['id'], new DateTimeImmutable($trip['departed_at']));
        } catch (Exception) {
            return null;
        }
    }
}
