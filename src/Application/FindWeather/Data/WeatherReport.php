<?php

declare(strict_types=1);

namespace App\Application\FindWeather\Data;

/** What one run of FindWeather did. */
final readonly class WeatherReport
{
    public function __construct(
        /** Activities that have their weather now. */
        public int $found,
        /** Activities without any: no positions, a file that cannot be read, or no weather known. */
        public int $without,
        /** Whether others may be waiting: after a full batch, or when the source failed for one of them. */
        public bool $more,
        /** Why the run stopped early; null when it ran through. */
        public ?string $error,
    ) {
    }
}
