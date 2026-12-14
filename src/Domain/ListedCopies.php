<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A title target whose copies are found from its whole list (Ride with GPS: its trip list has no
 * date filter and no order, so a search for one activity would have to read it all anyway). The
 * hub matches the list to its activities (MatchCopies) and renames by the id only.
 */
interface ListedCopies extends TitleTarget
{
    /** Every copy on the target, read whole, or why it could not be. */
    public function copies(): CopyListing;
}
