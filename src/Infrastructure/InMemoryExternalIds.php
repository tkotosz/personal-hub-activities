<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\ExternalIds;

final class InMemoryExternalIds implements ExternalIds
{
    /** @var array<string, array<string, string>> activity id => target => id there */
    private array $ids = [];

    public function of(ActivityId $activity): array
    {
        return $this->ids[$activity->asString()] ?? [];
    }

    public function remember(ActivityId $activity, string $target, string $externalId): void
    {
        $this->ids[$activity->asString()][$target] = $externalId;
    }
}
