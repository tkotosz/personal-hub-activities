<?php

declare(strict_types=1);

namespace App\Domain;

/** The hub's own lines (HubLines) that Strava has below each activity's description. */
interface SentLines
{
    /** The lines last sent, one below the other; empty when there were none. */
    public function of(ActivityId $activity): string;

    public function remember(ActivityId $activity, string $lines): void;
}
