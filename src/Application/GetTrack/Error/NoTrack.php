<?php

declare(strict_types=1);

namespace App\Application\GetTrack\Error;

/** No such activity, or one without a file (a manual entry), or a file that cannot be read. */
final readonly class NoTrack
{
    public function __construct(public string $reason)
    {
    }
}
