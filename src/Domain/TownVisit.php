<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A town whose official border an activity went inside. It counts as visited, and the town as
 * collected, only when the activity came near its center too.
 */
final readonly class TownVisit
{
    public function __construct(
        public string $townId,
        public string $name,
        /** When it first went inside the border. */
        public DateTimeImmutable $enteredAt,
        /** When it first came near the center; null: it only passed through the town's outskirts. */
        public ?DateTimeImmutable $reachedAt,
    ) {
    }

    public function reached(DateTimeImmutable $at): self
    {
        return new self($this->townId, $this->name, $this->enteredAt, $at);
    }
}
