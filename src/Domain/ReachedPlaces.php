<?php

declare(strict_types=1);

namespace App\Domain;

/** The summits and towns each activity reached. The hub's service `explore` finds them. */
interface ReachedPlaces
{
    /** Null: not known now. That is never the same as none: whoever writes about them waits. */
    public function known(): ?PlaceHistory;
}
