<?php

declare(strict_types=1);

namespace App\Domain;

/** A peak or pass an activity reached. */
final readonly class ReachedSummit
{
    public function __construct(
        /** The map's id of it, e.g. `node/123`. */
        public string $id,
        public string $name,
        /** Null when the map does not say. */
        public ?int $elevationMeters,
        /** Whether no activity reached it before. */
        public bool $isNew,
    ) {
    }
}
