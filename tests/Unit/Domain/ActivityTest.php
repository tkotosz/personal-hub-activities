<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Activity;
use App\Domain\ActivityName;
use App\Domain\ActivitySource;
use App\Domain\Description;
use App\Tests\TestActivity;
use PHPUnit\Framework\TestCase;

/**
 * The edge cases of the naming rule; the rule itself is told in features/sync_activities.feature
 * and features/import_strava_export.feature.
 */
final class ActivityTest extends TestCase
{
    public function testARenameToTheSameNameAndDescriptionChangesNothing(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride', description: 'Windy');
        [$same, $changed] = $activity->renamed(ActivityName::fromTrusted('Ride'), Description::fromTrusted('Windy'));
        self::assertFalse($changed);
        self::assertSame($activity, $same);
    }

    public function testTheSameOrAMissingClimbingOnGarminChangesNothing(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride')->climbedOnGarmin(150.0);
        self::assertSame($activity, $activity->climbedOnGarmin(150.4));
        self::assertSame($activity, $activity->climbedOnGarmin(null));
        self::assertSame(0.0, $activity->climbedOnGarmin(0.0)->elevationGainMeters);
    }

    public function testGarminWithoutADescriptionLeavesTheHubsDescription(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Ride', description: 'Set in the hub');
        [$seen, $changed] = $activity->seenOnGarmin(ActivityName::fromTrusted('Ride'), null);
        self::assertFalse($changed);
        self::assertSame('Set in the hub', $seen->description->asString());
    }

    public function testANewDescriptionOnGarminReplacesTheHubsOne(): void
    {
        $activity = TestActivity::fromGarmin(
            '1',
            '2026-12-01T08:00:00Z',
            'Ride',
            description: 'Old',
            garminDescription: 'Old',
        );
        [$seen, $changed] = $activity->seenOnGarmin(ActivityName::fromTrusted('Ride'), Description::fromTrusted('New'));
        self::assertTrue($changed);
        self::assertSame('New', $seen->description->asString());
        self::assertSame('New', $seen->garminDescription);
    }

    public function testGarminGoingBackToTheNameTheHubHasCountsAsSeenButNotChanged(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Hub name', garminName: 'Garmin name');
        [$seen, $changed] = $activity->seenOnGarmin(ActivityName::fromTrusted('Hub name'), null);
        self::assertFalse($changed);
        self::assertSame('Hub name', $seen->garminName);
    }

    public function testAnActivityFromAnExportKeepsItsNameOnAnotherImport(): void
    {
        $activity = TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Mine');
        $fromExport = new Activity(
            $activity->id,
            ActivitySource::StravaExport,
            null,
            $activity->sport,
            $activity->startedAt,
            $activity->durationSeconds,
            $activity->distanceMeters,
            $activity->elevationGainMeters,
            $activity->name,
            $activity->description,
            null,
            null,
            $activity->filePath,
        );
        [$named, $changed] = $fromExport->namedByExport(ActivityName::fromTrusted('From Strava'), Description::empty());
        self::assertFalse($changed, 'it got its name from the export when it was added; a rename since stays');
        self::assertSame('Mine', $named->name->asString());
    }
}
