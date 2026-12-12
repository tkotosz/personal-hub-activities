<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final readonly class PendingPush
{
    public function __construct(
        public ActivityId $activity,
        public string $target,
        public int $attempts,
        public ?DateTimeImmutable $nextAttemptAt,
        public ?string $lastError,
    ) {
    }
}
