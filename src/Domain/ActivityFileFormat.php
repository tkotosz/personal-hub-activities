<?php

declare(strict_types=1);

namespace App\Domain;

/** The formats an original activity file comes in; the value is its file extension. */
enum ActivityFileFormat: string
{
    /** Garmin's Flexible and Interoperable Data Transfer format: devices and Garmin Connect. */
    case Fit = 'fit';
    /** GPS Exchange Format: what Strava keeps for activities recorded in its own app. */
    case Gpx = 'gpx';
    /** Garmin's Training Center XML: older uploads, kept by Strava as they came. */
    case Tcx = 'tcx';
}
