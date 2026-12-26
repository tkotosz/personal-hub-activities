<?php

declare(strict_types=1);

namespace App\Application\FindEnds\Data;

/** What one run of FindEnds did. */
final readonly class EndsReport
{
    public function __construct(
        /** Activities whose start, end and route are known now. */
        public int $found,
        /** Activities without any: no positions, or a file that cannot be read. */
        public int $without,
        /** Whether others may be waiting: after a full batch. */
        public bool $more,
        /** Why the run stopped early; null when it ran through. */
        public ?string $error,
    ) {
    }
}
