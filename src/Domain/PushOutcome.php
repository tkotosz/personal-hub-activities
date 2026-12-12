<?php

declare(strict_types=1);

namespace App\Domain;

/** What a push to a title target came to. */
enum PushOutcome: string
{
    /** Renamed there. */
    case Pushed = 'pushed';
    /** Its copy is not there (yet): Garmin may not have uploaded it; tried again later. */
    case NotThereYet = 'not-there-yet';
    /** The target failed (down, refused): tried again later. */
    case Failed = 'failed';
}
