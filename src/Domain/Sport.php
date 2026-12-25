<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;

/**
 * A sport, as Garmin names its activity types (`cycling`, `running`, `hiking`, …), except that every
 * ride outdoors is `cycling`: Garmin's `road_biking`, `gravel_cycling` and so on are not told apart.
 * Rides that are not outdoors (`virtual_ride`, `indoor_cycling`) stay sports of their own.
 */
final readonly class Sport
{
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

    public static function other(): self
    {
        return new self('other');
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
