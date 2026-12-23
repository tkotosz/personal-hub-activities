<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\SentLines;

final class InMemorySentLines implements SentLines
{
    /** @var array<string, string> by activity id */
    private array $lines = [];

    public function of(ActivityId $activity): string
    {
        return $this->lines[$activity->asString()] ?? '';
    }

    public function remember(ActivityId $activity, string $lines): void
    {
        $this->lines[$activity->asString()] = $lines;
    }
}
