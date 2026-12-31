<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Domain\Activity;
use App\Domain\PlaceHistory;
use App\Domain\ReachedSummit;

/**
 * The summits in the order they were reached: `⛰️ Kettle Hill (1,204 m) 🆕 • ⛰️ Lantern Rock`; the
 * height is left out when the map does not say it, and 🆕 is one no earlier activity reached.
 */
final readonly class SummitLine implements HubLine
{
    private const string SUMMIT = '⛰️ ';
    private const string FIRST_TIME = ' 🆕';

    public function of(Activity $activity, PlaceHistory $places): ?string
    {
        $summits = $places->of($activity->id)->summits;

        return $summits === [] ? null : implode(' • ', array_map(self::summit(...), $summits));
    }

    public function recognizes(string $line): bool
    {
        // The app that wrote such lines before signs them with its address, after this sign.
        return str_starts_with($line, self::SUMMIT) && !str_contains($line, '🌐');
    }

    private static function summit(ReachedSummit $summit): string
    {
        return self::SUMMIT . $summit->name
            . ($summit->elevationMeters === null ? '' : sprintf(' (%s m)', number_format($summit->elevationMeters)))
            . ($summit->isNew ? self::FIRST_TIME : '');
    }
}
