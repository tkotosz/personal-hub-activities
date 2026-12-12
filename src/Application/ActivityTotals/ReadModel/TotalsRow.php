<?php

declare(strict_types=1);

namespace App\Application\ActivityTotals\ReadModel;

/** One group's totals: `key` is `2026`, `2026-11`, `2026-W47` (ISO week), a sport, or `all`. */
final readonly class TotalsRow
{
    public function __construct(
        public string $key,
        public int $count,
        public float $distanceMeters,
        public int $durationSeconds,
        public float $elevationGainMeters,
    ) {
    }
}
