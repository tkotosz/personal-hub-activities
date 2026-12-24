<?php

declare(strict_types=1);

namespace App\Application\FindTowns\Data;

/** What one run of FindTowns did. */
final readonly class TownVisitsReport
{
    public function __construct(
        public int $checked,
        /** Towns the activities checked went through. */
        public int $visits,
        /** Activities whose file cannot be read: checked, without towns. */
        public int $unreadable,
        /** Whether a full batch was checked, so more may be waiting. */
        public bool $more,
        /** Why the run stopped early; null when it ran through. */
        public ?string $error,
    ) {
    }
}
