<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Domain\Activity;
use App\Domain\PlaceHistory;
use App\Domain\ReachedTown;

/**
 * The towns it was the first activity to reach (ReachedPlaces), in the order they were entered:
 * `🏘️ 🆕 Riverton • Lakeside • Cedar Falls`. A long ride can have dozens, so only the first ones are
 * named and the others counted: `… • +19 more`. No line without a new one.
 */
final readonly class TownLine implements HubLine
{
    private const string START = '🏘️ 🆕 ';
    private const int NAMED = 8;

    public function of(Activity $activity, PlaceHistory $places): ?string
    {
        $new = array_values(array_filter(
            $places->of($activity->id)->towns,
            static fn (ReachedTown $town): bool => $town->isNew,
        ));
        if ($new === []) {
            return null;
        }
        $names = array_map(static fn (ReachedTown $t): string => $t->name, array_slice($new, 0, self::NAMED));
        if (count($new) > self::NAMED) {
            $names[] = sprintf('+%d more', count($new) - self::NAMED);
        }

        return self::START . implode(' • ', $names);
    }

    public function recognizes(string $line): bool
    {
        return str_starts_with($line, self::START);
    }
}
