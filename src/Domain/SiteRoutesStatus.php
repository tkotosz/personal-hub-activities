<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The routes on the owner's site as the owner sees them: whether they are shown, and how many. */
final readonly class SiteRoutesStatus
{
    public function __construct(
        public bool $isShown,
        public int $routeCount,
        /** When they last became others; null while they are not shown. */
        public ?DateTimeImmutable $renewedAt,
    ) {
    }
}
