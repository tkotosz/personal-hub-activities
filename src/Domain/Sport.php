<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * A sport, as Garmin names its activity types (`cycling`, `running`, `hiking`, …), except that every
 * ride outdoors is `cycling`: Garmin's `road_biking`, `gravel_cycling` and so on are not told apart.
 * Rides that are not outdoors (`virtual_ride`, `indoor_cycling`) stay sports of their own.
 *
 * What was done on the roads of a game begins with `virtual_`, whatever it was: the owner was not where its track is.
 */
final readonly class Sport
{
    /** What every virtual sport begins with. The hub's service explore goes by it too. */
    public const string VIRTUAL = 'virtual_';
    private const int LONGEST = 64;
    private const string CYCLING = 'cycling';
    /** Garmin's kinds of outdoor rides, all `cycling` here. */
    private const array KINDS_OF_CYCLING = [
        'road_biking', 'mountain_biking', 'gravel_cycling', 'cyclocross', 'downhill_biking', 'recumbent_cycling',
        'e_bike_fitness', 'e_bike_mountain',
    ];

    private function __construct(private string $key)
    {
    }

    public static function from(string $key): self|InvalidValue
    {
        $key = strtolower(trim($key));

        if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
            return new InvalidValue('sport', 'INVALID_SPORT', 'Not a sport.');
        }

        return new self(in_array($key, self::KINDS_OF_CYCLING, true) ? self::CYCLING : $key);
    }

    public static function fromTrusted(string $key): self
    {
        $parsed = self::from($key);
        if ($parsed instanceof InvalidValue) {
            throw new RuntimeException(sprintf('Sport "%s" is not valid.', $key));
        }

        return $parsed;
    }

    /** @param string $kind what was done, in whatever words: `Ride`, `e_biking`; none: an `activity` */
    public static function virtual(string $kind): self
    {
        $key = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($kind)), '_');

        return new self(substr(self::VIRTUAL . ($key === '' ? 'activity' : $key), 0, self::LONGEST));
    }

    public static function other(): self
    {
        return new self('other');
    }

    public function isVirtual(): bool
    {
        return str_starts_with($this->key, self::VIRTUAL);
    }

    public function asString(): string
    {
        return $this->key;
    }

    public function equals(self $other): bool
    {
        return $this->key === $other->key;
    }
}
