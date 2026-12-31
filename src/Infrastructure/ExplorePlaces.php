<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\PlaceHistory;
use App\Domain\PlacesReached;
use App\Domain\ReachedPlaces;
use App\Domain\ReachedSummit;
use App\Domain\ReachedTown;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The summits and towns from the hub's service `explore`, those of every activity in one question. The answer is kept
 * for a minute, also when there was none: a run asks for each activity it compares. While explore looks the activities
 * up again (a border or a peak changed), its answer is not used, as a place may seem new then that is not.
 */
final class ExplorePlaces implements ReachedPlaces
{
    private const string QUERY = '{ placesReached { isCurrent activities { id'
        . ' summits { summit { id name elevationMeters } isFirst } towns { town { id name } isFirst } } } }';
    private const int KEPT_SECONDS = 60;
    private const int TIMEOUT_SECONDS = 15;

    private ?PlaceHistory $last = null;
    private ?int $askedAt = null;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly string $url,
        private readonly string $serviceToken,
    ) {
    }

    public function known(): ?PlaceHistory
    {
        $now = $this->clock->now()->getTimestamp();
        if ($this->askedAt === null || $now - $this->askedAt >= self::KEPT_SECONDS) {
            $this->askedAt = $now;
            try {
                $this->last = $this->ask();
            } catch (ExceptionInterface | RuntimeException $e) {
                $this->last = null;
                $this->logger->warning('The places are not known now: {problem}', ['problem' => $e->getMessage()]);
            }
        }

        return $this->last;
    }

    /** @throws ExceptionInterface|RuntimeException */
    private function ask(): ?PlaceHistory
    {
        $answer = $this->http->request('POST', $this->url, [
            'auth_bearer' => $this->serviceToken,
            'json' => ['query' => self::QUERY],
            'timeout' => self::TIMEOUT_SECONDS,
        ])->toArray();
        $reached = self::in(self::in($answer, 'data'), 'placesReached');
        if (($reached['isCurrent'] ?? null) !== true) {
            return null;
        }
        $places = [];
        foreach (self::in($reached, 'activities') as $activity) {
            $places[self::text($activity, 'id')] = new PlacesReached(
                array_values(array_map(self::summit(...), self::in($activity, 'summits'))),
                array_values(array_map(self::town(...), self::in($activity, 'towns'))),
            );
        }

        return new PlaceHistory($places);
    }

    private static function summit(mixed $reached): ReachedSummit
    {
        $summit = self::in($reached, 'summit');
        $height = $summit['elevationMeters'] ?? null;

        return new ReachedSummit(
            self::text($summit, 'id'),
            self::text($summit, 'name'),
            is_int($height) ? $height : null,
            self::isTrue($reached, 'isFirst'),
        );
    }

    private static function town(mixed $reached): ReachedTown
    {
        $town = self::in($reached, 'town');

        return new ReachedTown(
            self::text($town, 'id'),
            self::text($town, 'name'),
            self::isTrue($reached, 'isFirst'),
        );
    }

    /** @return array<array-key, mixed> */
    private static function in(mixed $values, string $name): array
    {
        $value = is_array($values) ? $values[$name] ?? null : null;

        return is_array($value) ? $value : throw new RuntimeException("The answer has no $name.");
    }

    private static function text(mixed $values, string $name): string
    {
        $value = is_array($values) ? $values[$name] ?? null : null;

        return is_string($value) ? $value : throw new RuntimeException("The answer has no $name.");
    }

    private static function isTrue(mixed $values, string $name): bool
    {
        $value = is_array($values) ? $values[$name] ?? null : null;

        return is_bool($value) ? $value : throw new RuntimeException("The answer has no $name.");
    }
}
