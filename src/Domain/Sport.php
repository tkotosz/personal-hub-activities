<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;

/** A sport, as Garmin names its activity types (`cycling`, `running`, `hiking`, …). */
final readonly class Sport
{
    private function __construct(private string $key)
    {
    }

    public static function from(string $key): self|InvalidValue
    {
        $key = strtolower(trim($key));

        return preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) === 1
            ? new self($key)
            : new InvalidValue('sport', 'INVALID_SPORT', 'Not a sport.');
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
