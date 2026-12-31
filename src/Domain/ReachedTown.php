<?php

declare(strict_types=1);

namespace App\Domain;

/** A town an activity reached: it came near its center. */
final readonly class ReachedTown
{
    public function __construct(
        /** The map's id of it, e.g. `relation/123`. */
        public string $id,
        public string $name,
        /** Whether no activity reached it before. */
        public bool $isNew,
    ) {
    }
}
