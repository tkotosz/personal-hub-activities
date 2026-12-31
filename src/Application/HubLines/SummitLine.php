<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Domain\Activity;
use App\Domain\SummitVisit;
use App\Domain\SummitVisits;
use App\Domain\TownHistory;

/**
 * The summits in the order they were reached: `⛰️ Kettle Hill (1,204 m) 🆕 • ⛰️ Lantern Rock`; the
 * height is left out when the map does not say it, and 🆕 is one no earlier activity reached.
 */
final readonly class SummitLine implements HubLine
{
    private const string SUMMIT = '⛰️ ';
    private const string FIRST_TIME = ' 🆕';

    public function __construct(private SummitVisits $visits)
    {
    }

    public function of(Activity $activity, TownHistory $towns): ?string
    {
        $visits = $this->visits->of($activity->id) ?? [];

        return $visits === [] ? null : implode(' • ', array_map($this->summit(...), $visits));
    }

    public function recognizes(string $line): bool
    {
        // The app that wrote such lines before signs them with its address, after this sign.
        return str_starts_with($line, self::SUMMIT) && !str_contains($line, '🌐');
    }

    private function summit(SummitVisit $visit): string
    {
        $height = $visit->peak->elevationMeters;

        return self::SUMMIT . $visit->peak->name
            . ($height === null ? '' : sprintf(' (%s m)', number_format($height)))
            . ($this->visits->reachedBefore($visit->peak->id, $visit->reachedAt) ? '' : self::FIRST_TIME);
    }
}
