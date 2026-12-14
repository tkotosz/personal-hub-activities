<?php

declare(strict_types=1);

namespace App\Application\Jobs;

/** Link the activities without a link: look up their copies on Strava (FindLinks), match Ride with
 * GPS's trip list to them (MatchCopies). */
final readonly class FindLinksRequested
{
}
