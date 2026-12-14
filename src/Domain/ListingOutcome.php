<?php

declare(strict_types=1);

namespace App\Domain;

/** What reading a target's whole list of copies came to. */
enum ListingOutcome: string
{
    /** Every page was read: the list is whole. */
    case Complete = 'complete';
    /** The owner has not connected the target (or it is not set up here). */
    case NotConnected = 'not-connected';
    /** The list could not be read whole (down, refused, an answer that is not a list, too long):
     * a copy missing from a partial list says nothing about the copy. */
    case Failed = 'failed';
}
