<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The owner's account at a title target (Strava, Ride with GPS), as far as the hub can use it:
 * connected and granted to activities on the admin app's Connections screen (personal-hub's
 * connections service holds the tokens).
 */
interface TitleTargetAccount
{
    /** The same short name as the title target's (`strava`, `ridewithgps`). */
    public function name(): string;

    /** Whether activities gets a token for it now. */
    public function connected(): bool;
}
