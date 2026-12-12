<?php

declare(strict_types=1);

namespace App\Application\Jobs;

/** Import a Strava export from the hub's files. */
final readonly class ImportRequested
{
    public function __construct(public string $path)
    {
    }
}
