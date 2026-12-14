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

    public function onTarget(string $target): array
    {
        $ids = [];
        foreach ($this->ids as $activity => $targets) {
            if (isset($targets[$target])) {
                $ids[$activity] = $targets[$target];
            }
        }

        return $ids;
    }

    public function remember(ActivityId $activity, string $target, string $externalId): void
    {
        $this->ids[$activity->asString()][$target] = $externalId;
    }

    public function forget(ActivityId $activity, string $target): void
    {
        unset($this->ids[$activity->asString()][$target]);
    }
}
