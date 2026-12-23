<?php

declare(strict_types=1);

namespace App\Application\FindSummits\Data;

/** What one run of FindSummits did. */
final readonly class SummitsReport
{
    public function __construct(
        public int $checked,
        /** Summits reached by the activities checked. */
        public int $visits,
        /** Activities whose file cannot be read: checked, without summits. */
        public int $unreadable,
        /** Whether a full batch was checked, so more may be waiting. */
        public bool $more,
        /** Why the run stopped early; null when it ran through. */
        public ?string $error,
    ) {
    }
}
