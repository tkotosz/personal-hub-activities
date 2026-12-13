<?php

declare(strict_types=1);

namespace App\Application\Jobs;

/** Import a Garmin account export from the hub's files. */
final readonly class GarminImportRequested
{
    public function __construct(public string $path)
    {
    }
}
