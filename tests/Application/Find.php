<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Activity;
use App\Domain\GarminActivityId;
use App\Infrastructure\InMemoryActivities;
use Webmozart\Assert\Assert;

/** Finds an activity of the hub by the Garmin id the features name it by. */
final class Find
{
    private function __construct()
    {
    }

    public static function activity(InMemoryActivities $activities, string $garminId): Activity
    {
        $activity = $activities->byGarminId(GarminActivityId::fromTrusted($garminId));
        Assert::notNull($activity, sprintf('No activity %s in the hub.', $garminId));

        return $activity;
    }
}
