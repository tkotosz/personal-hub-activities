<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListActivities\ReadModel\ActivityView;
use App\Domain\Activity;
use App\Domain\ExternalIds;

/** An activity as the read model shows it, for both read model adapters. */
final class Views
{
    private function __construct()
    {
    }

    /** @param array<string, string> $externalIds target name => id there */
    public static function of(Activity $a, array $externalIds, bool $isOffSite): ActivityView
    {
        return new ActivityView(
            $a->id->asString(),
            $a->source->value,
            $a->garminId?->asString(),
            $a->sport->asString(),
            $a->startedAt,
            $a->durationSeconds,
            $a->distanceMeters,
            $a->elevationGainMeters,
            $a->name->asString(),
            $a->description->asString(),
            $a->filePath,
            $externalIds[ExternalIds::STRAVA] ?? null,
            $externalIds[ExternalIds::RIDEWITHGPS] ?? null,
            $isOffSite,
        );
    }
}
