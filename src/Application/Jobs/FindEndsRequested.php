<?php

declare(strict_types=1);

namespace App\Application\Jobs;

/** Read where the activities not read yet started and ended: after a sync, and every hour. */
final readonly class FindEndsRequested
{
}
