<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ReachedTown;
use App\Domain\ReachedTowns;
use App\Domain\TownHistory;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The towns from the hub's service `explore`, those of every activity in one question. The answer is kept for a
 * minute, also when there was none: a run asks for each activity it compares. While explore looks the activities up
 * again (a border changed), its answer is not used, as a town may seem new then that is not.
 */
final class ExploreTowns implements ReachedTowns
{
    private const string QUERY = '{ placesReached { isCurrent activities { id towns { town { id name } isFirst } } } }';
    private const int KEPT_SECONDS = 60;
    private const int TIMEOUT_SECONDS = 15;

    private ?TownHistory $last = null;
    private ?int $askedAt = null;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly string $url,
        private readonly string $serviceToken,
    ) {
    }

    public function known(): ?TownHistory
    {
        $now = $this->clock->now()->getTimestamp();
        if ($this->askedAt === null || $now - $this->askedAt >= self::KEPT_SECONDS) {
            $this->askedAt = $now;
            try {
                $this->last = $this->ask();
            } catch (ExceptionInterface | RuntimeException $e) {
                $this->last = null;
                $this->logger->warning('The towns are not known now: {problem}', ['problem' => $e->getMessage()]);
            }
        }

        return $this->last;
    }

    /** @throws ExceptionInterface|RuntimeException */
    private function ask(): ?TownHistory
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
        $towns = [];
        foreach (self::in($reached, 'activities') as $activity) {
            $towns[self::text($activity, 'id')] = array_values(array_map(
                static fn (mixed $one): ReachedTown => new ReachedTown(
                    self::text(self::in($one, 'town'), 'id'),
                    self::text(self::in($one, 'town'), 'name'),
                    self::isTrue($one, 'isFirst'),
                ),
                self::in($activity, 'towns'),
            ));
        }

        return new TownHistory($towns);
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
