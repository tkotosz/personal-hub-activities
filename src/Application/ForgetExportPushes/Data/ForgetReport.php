<?php

declare(strict_types=1);

namespace App\Application\ForgetExportPushes\Data;

final readonly class ForgetReport
{
    public function __construct(
        /** Strava pushes no longer owed: the activity's name is the one Strava's export has. */
        public int $forgotten,
        public ?string $error,
    ) {
    }
}
