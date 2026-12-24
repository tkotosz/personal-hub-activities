<?php

declare(strict_types=1);

namespace App\Application\RefreshTowns\Data;

/** What one run of RefreshTowns did. */
final readonly class TownsReport
{
    public function __construct(
        /** @var list<string> the countries refreshed */
        public array $refreshed,
        /** Why the run stopped early; null when every country due was refreshed. */
        public ?string $error,
        /** Whether it stopped because the map was busy: worth asking again soon. */
        public bool $busy = false,
    ) {
    }
}
