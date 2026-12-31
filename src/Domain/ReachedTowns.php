<?php

declare(strict_types=1);

namespace App\Domain;

/** The towns each activity reached. The hub's service `explore` finds them. */
interface ReachedTowns
{
    /** Null: not known now. That is never the same as no towns: whoever writes about them waits. */
    public function known(): ?TownHistory;
}
