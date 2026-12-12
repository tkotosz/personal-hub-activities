<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListActivities\ReadModel\ActivityView;
use App\Domain\Activity;

/** An activity as the read model shows it, for both read model adapters. */
final class Views
{
    private function __construct()
    {
    }

    public static function of(Activity $a): ActivityView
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
        );
    }
}
