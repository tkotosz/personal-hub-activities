<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** An activity's name: trimmed, 1 to 255 characters (Strava's and Ride with GPS's limit). */
final readonly class ActivityName
{
    public const int MAX_LENGTH = 255;

    private function __construct(private string $name)
    {
    }

    public static function from(string $name): self|InvalidValue
    {
        $name = trim($name);

        return match (true) {
            $name === '' => new InvalidValue('name', 'REQUIRED', 'The name is empty.'),
            mb_strlen($name) > self::MAX_LENGTH => new InvalidValue(
                'name',
                'TOO_LONG',
                sprintf('The name is longer than %d characters.', self::MAX_LENGTH),
            ),
            default => new self($name),
        };
    }

    /** A name from a store or another service (Garmin, an export): refused only if broken. */
    public static function fromTrusted(string $name): self
    {
        $parsed = self::from($name);
        if ($parsed instanceof InvalidValue) {
            throw new RuntimeException('A stored or synced activity name is not valid: ' . $parsed->message);
        }

        return $parsed;
    }

    public function asString(): string
    {
        return $this->name;
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
