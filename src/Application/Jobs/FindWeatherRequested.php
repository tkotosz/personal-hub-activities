<?php

declare(strict_types=1);

namespace App\Application\Jobs;

/** Look up the weather of the activities that have none yet: after a sync, and every hour. */
final readonly class FindWeatherRequested
{
}
