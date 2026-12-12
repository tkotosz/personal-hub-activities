<?php

declare(strict_types=1);

namespace App\Domain;

/** Where an activity came from. */
enum ActivitySource: string
{
    case Garmin = 'garmin';
    case StravaExport = 'strava-export';
}
