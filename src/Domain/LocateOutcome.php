<?php

declare(strict_types=1);

namespace App\Domain;

/** What looking for an activity's copy on a title target came to. */
enum LocateOutcome: string
{
    /** Its copy is there; its id comes with the result. */
    case Found = 'found';
    /** No copy started within the match window: it may come later (Garmin uploads with a delay)
     * or never (an activity only on Garmin). */
    case NotFound = 'not-found';
    /** The owner has not connected the target (or it is not set up here). */
    case NotConnected = 'not-connected';
    /** The target failed (down, refused, over its rate limit). */
    case Failed = 'failed';
}
