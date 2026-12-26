<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\ActivityName;
use App\Domain\ActivitySource;
use App\Domain\Description;
use App\Domain\GarminActivity;
use App\Domain\GarminActivityId;
use App\Domain\Sport;
use DateTimeImmutable;
use Symfony\Component\Uid\UuidV7;

/** Valid activities for tests (a mistake in a test's values throws). */
final class TestActivity
{
    private function __construct()
    {
    }

    public static function fromGarmin(
        string $garminId,
        string $start,
        string $name,
        ?string $garminName = null,
        string $sport = 'cycling',
        string $description = '',
        ?string $garminDescription = null,
        float $meters = 20000.0,
        int $seconds = 3600,
        ?float $climb = 150.0,
        bool $manual = false,
    ): Activity {
        $startedAt = new DateTimeImmutable($start);

        return new Activity(
            ActivityId::fromStored(UuidV7::generate($startedAt)),
            ActivitySource::Garmin,
            GarminActivityId::fromTrusted($garminId),
            Sport::fromTrusted($sport),
            $startedAt,
            $seconds,
            $meters,
            $climb,
            ActivityName::fromTrusted($name),
            Description::fromTrusted($description),
            $garminName ?? $name,
            $garminDescription,
            $manual ? null : 'activities/' . $startedAt->format('Y') . '/' . $garminId . '.fit',
        );
    }

    /** An activity the hub added from a Strava export (no Garmin id, no Garmin name). */
    public static function fromStravaExport(
        string $stravaId,
        string $start,
        string $name,
        string $sport = 'cycling',
    ): Activity {
        $startedAt = new DateTimeImmutable($start);

        return new Activity(
            ActivityId::fromStored(UuidV7::generate($startedAt)),
            ActivitySource::StravaExport,
            null,
            Sport::fromTrusted($sport),
            $startedAt,
            3600,
            20000.0,
            150.0,
            ActivityName::fromTrusted($name),
            Description::fromTrusted(''),
            null,
            null,
            'activities/' . $startedAt->format('Y') . '/strava-' . $stravaId . '.fit',
        );
    }

    public static function listed(
        string $garminId,
        string $start,
        string $name,
        string $sport = 'cycling',
        ?string $description = null,
        bool $manual = false,
        float $meters = 20000.0,
        int $seconds = 3600,
    ): GarminActivity {
        return new GarminActivity(
            GarminActivityId::fromTrusted($garminId),
            Sport::fromTrusted($sport),
            new DateTimeImmutable($start),
            $seconds,
            $meters,
            150.0,
            ActivityName::fromTrusted($name),
            $description === null ? null : Description::fromTrusted($description),
            $manual,
        );
    }
}
