<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;

/**
 * An activity's own id: a UUIDv7 made from the activity's start time (Activities::nextId()), so
 * ids sort as the activities happened.
 */
final readonly class ActivityId
{
    private function __construct(private string $id)
    {
    }

    public static function from(string $id): self|InvalidValue
    {
        $id = strtolower($id);

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id) === 1
            ? new self($id)
            : new InvalidValue('id', 'INVALID_ID', 'Not an activity id.');
    }

    /** For values from a trusted store: a mistake there is a bug, not a user error. */
    public static function fromStored(string $id): self
    {
        $parsed = self::from($id);
        if ($parsed instanceof InvalidValue) {
            throw new RuntimeException(sprintf('Stored activity id "%s" is not valid.', $id));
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
