<?php

declare(strict_types=1);

namespace App\Application\FindLinks\Data;

/** What one run of FindLinks did, over all targets. */
final readonly class LinksReport
{
    public function __construct(
        /** Copies found: their ids are kept. */
        public int $found,
        /** Lookups that found no copy: tried again later. */
        public int $notFound,
        /** Targets that failed (down, refused, rate limit): their lookups stopped for this run. */
        public int $failed,
    ) {
    }
}
