<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityName;
use App\Domain\Description;
use App\Domain\Garmin;
use App\Domain\GarminActivity;
use App\Domain\GarminActivityId;
use App\Domain\GarminKey;
use App\Domain\GarminUnavailable;
use App\Domain\InvalidValue;
use App\Domain\Sport;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use Safe\Exceptions\JsonException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use ZipArchive;

use function Safe\file_put_contents;
use function Safe\json_decode;
use function Safe\tempnam;

/**
 * Garmin Connect's Personal API (https://personal.connectapi.garmin.com): the key is exchanged
 * for an access token (24 hours; no refresh token: asked again with the key), then the activity
 * list is read a page at a time and original files are downloaded as ZIPs holding the FIT file.
 * Read-only: nothing is ever written to Garmin.
 */
final class HttpGarmin implements Garmin
{
    private const string TOKEN_PATH = '/personalapitoken-service/personal-api/personal-api-key/token';
    private const int PAGE = 100;
    /** Ask for a new token when the one held has less than this left. */
    private const int TOKEN_MARGIN_SECONDS = 3600;

    private ?string $token = null;
    private int $tokenExpiresAt = 0;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly GarminKey $key,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly string $garminBaseUrl,
    ) {
    }

    public function activities(): iterable
    {
        for ($start = 0;; $start += self::PAGE) {
            $items = $this->json(
                '/activitylist-service/activities/search/activities',
                ['start' => $start, 'limit' => self::PAGE],
            );
            if (!is_array($items) || $items === []) {
                return;
            }
            foreach ($items as $item) {
                $activity = is_array($item) ? $this->activity($item) : null;
                if ($activity !== null) {
                    yield $activity;
                }
            }
            if (count($items) < self::PAGE) {
                return;
            }
        }
    }

    public function originalFile(GarminActivityId $id): string
    {
        $zip = $this->get(
            '/download-service/files/activity/' . $id->asString(),
            [],
            'application/zip, application/x-zip-compressed, application/octet-stream',
        );

        return self::fitIn($zip, $id);
    }

    /**
     * One listed activity; one Garmin gives in a shape not expected is skipped (logged), not
     * fatal: the rest still comes in.
     *
     * @param array<mixed> $item
     */
    private function activity(array $item): ?GarminActivity
    {
        $id = GarminActivityId::from(is_int($item['activityId'] ?? null) ? (string) $item['activityId'] : '');
        $type = is_array($item['activityType'] ?? null) ? $item['activityType'] : [];
        $sport = Sport::from(is_string($type['typeKey'] ?? null) ? $type['typeKey'] : 'other');
        $start = is_string($item['startTimeGMT'] ?? null)
            ? DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $item['startTimeGMT'], new DateTimeZone('UTC'))
            : false;
        $rawName = is_string($item['activityName'] ?? null) && trim($item['activityName']) !== ''
            ? $item['activityName']
            : 'Activity';
        $name = ActivityName::from(mb_substr($rawName, 0, ActivityName::MAX_LENGTH));
        $description = is_string($item['description'] ?? null) ? Description::from($item['description']) : null;
        $invalid = $id instanceof InvalidValue || $name instanceof InvalidValue || $description instanceof InvalidValue;
        if ($invalid || $start === false) {
            $this->logger->warning('Garmin listed an activity in an unexpected shape; skipped.', [
                'garminId' => $item['activityId'] ?? null,
            ]);

            return null;
        }

        return new GarminActivity(
            $id,
            $sport instanceof InvalidValue ? Sport::other() : $sport,
            $start,
            (int) round(self::number($item['duration'] ?? null) ?? 0.0),
            self::number($item['distance'] ?? null) ?? 0.0,
            self::number($item['elevationGain'] ?? null),
            $name,
            $description,
            ($item['manualActivity'] ?? false) === true || ($item['isManualActivity'] ?? false) === true,
        );
    }

    /** @param array<string, int|string> $query */
    private function json(string $path, array $query): mixed
    {
        $body = $this->get($path, $query, 'application/json');
        try {
            return $body === '' ? null : json_decode($body, true);
        } catch (JsonException $e) {
            throw new GarminUnavailable(sprintf('Garmin answered %s with something that is not JSON.', $path), 0, $e);
        }
    }

    /** @param array<string, int|string> $query */
    private function get(string $path, array $query, string $accept): string
    {
        try {
            $response = $this->http->request('GET', $this->garminBaseUrl . $path, [
                'query' => $query,
                'headers' => ['Authorization' => 'Bearer ' . $this->token(), 'Accept' => $accept],
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new GarminUnavailable(sprintf('Garmin answered %d to %s.', $status, $path));
            }

            return $response->getContent();
        } catch (ExceptionInterface $e) {
            throw new GarminUnavailable('Garmin cannot be reached: ' . $e->getMessage(), 0, $e);
        }
    }

    private function token(): string
    {
        $now = $this->clock->now()->getTimestamp();
        if ($this->token !== null && $this->tokenExpiresAt - $now > self::TOKEN_MARGIN_SECONDS) {
            return $this->token;
        }
        try {
            $key = $this->key->current() ?? throw GarminUnavailable::noKey();
        } catch (RuntimeException $e) {
            if ($e instanceof GarminUnavailable) {
                throw $e;
            }
            // the connections service did not answer: the next run tries again
            throw new GarminUnavailable('The Garmin key could not be read now: ' . $e->getMessage(), 0, $e);
        }
        try {
            $response = $this->http->request('POST', $this->garminBaseUrl . self::TOKEN_PATH, [
                'headers' => ['Authorization' => 'ApiKey ' . $key, 'Accept' => '*/*'],
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new GarminUnavailable(sprintf(
                    'Garmin refused the Personal API key (%d): it may have expired or been deleted.',
                    $status,
                ));
            }
            $token = trim($response->getContent());
        } catch (ExceptionInterface $e) {
            throw new GarminUnavailable('Garmin cannot be reached: ' . $e->getMessage(), 0, $e);
        }
        $this->token = $token;
        $this->tokenExpiresAt = self::expiryOf($token) ?? $now + 23 * 3600;

        return $token;
    }

    /** The `exp` claim of a JWT access token, unverified (only to know when to ask again). */
    private static function expiryOf(string $token): ?int
    {
        $parts = explode('.', $token);
        // base64_decode() gives false for text that is not base64: an answer here, not a failure
        $payload = count($parts) === 3
            ? base64_decode(strtr($parts[1], '-_', '+/'), true) // @phpstan-ignore theCodingMachineSafe.function
            : false;
        try {
            $claims = is_string($payload) ? json_decode($payload, true) : null;
        } catch (JsonException) {
            return null;
        }

        return is_array($claims) && is_int($claims['exp'] ?? null) ? $claims['exp'] : null;
    }

    private static function number(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? (float) $value : null;
    }

    /** The FIT file inside the ZIP Garmin sends. */
    public static function fitIn(string $zip, GarminActivityId $id): string
    {
        try {
            $temporary = tempnam(sys_get_temp_dir(), 'garmin-');
            file_put_contents($temporary, $zip);
        } catch (FilesystemException $e) {
            throw new GarminUnavailable('No temporary file for the download: ' . $e->getMessage(), 0, $e);
        }
        try {
            $archive = new ZipArchive();
            if ($archive->open($temporary) !== true) {
                throw new GarminUnavailable(sprintf('The download of activity %s is not a ZIP.', $id->asString()));
            }
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $name = $archive->getNameIndex($i);
                if (is_string($name) && str_ends_with(strtolower($name), '.fit')) {
                    $fit = $archive->getFromIndex($i);
                    $archive->close();
                    if (!is_string($fit)) {
                        break;
                    }

                    return $fit;
                }
            }
            throw new GarminUnavailable(sprintf('The download of activity %s holds no FIT file.', $id->asString()));
        } finally {
            // a temporary file left behind is harmless
            @unlink($temporary); // @phpstan-ignore theCodingMachineSafe.function
        }
    }
}
