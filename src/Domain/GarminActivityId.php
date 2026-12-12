<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;

/** Garmin Connect's id of an activity: a positive whole number, kept as digits. */
final readonly class GarminActivityId
{
    private function __construct(private string $id)
    {
    }

    public static function from(string $id): self|InvalidValue
    {
        return preg_match('/^[1-9][0-9]{0,18}$/', $id) === 1
            ? new self($id)
            : new InvalidValue('garminId', 'INVALID_GARMIN_ID', 'Not a Garmin activity id.');
    }

    public static function fromTrusted(string $id): self
    {
        $parsed = self::from($id);
        if ($parsed instanceof InvalidValue) {
            throw new RuntimeException(sprintf('Garmin activity id "%s" is not valid.', $id));
        }

        return $parsed;
    }

    public function asString(): string
    {
        return $this->id;
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
