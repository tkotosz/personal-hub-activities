<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Application\FindTowns\FindTowns;
use App\Domain\Activity;
use App\Domain\TownVisit;
use App\Domain\TownVisits;

/**
 * The towns it was the first activity to reach (TownsEntered), in the order they were entered:
 * `🏘️ 🆕 Riverton • Lakeside • Cedar Falls`. A long ride can have dozens, so only the first ones are
 * named and the others counted: `… • +19 more`. No line without a new one.
 */
final readonly class TownLine implements HubLine
{
    private const string START = '🏘️ 🆕 ';
    private const int NAMED = 8;

    public function __construct(private TownVisits $visits)
    {
    }

    public function of(Activity $activity): ?string
    {
        // Which are new is only known once every earlier activity was looked at.
        if (!$this->visits->checkedUntil($activity->startedAt, FindTowns::SPORTS_LEFT_OUT)) {
            return null;
        }
        $new = array_values(array_filter(
            $this->visits->of($activity->id) ?? [],
            fn (TownVisit $v): bool => $v->reachedAt !== null
                && !$this->visits->reachedBefore($v->townId, $v->reachedAt),
        ));
        if ($new === []) {
            return null;
        }
        $names = array_map(static fn (TownVisit $v): string => $v->name, array_slice($new, 0, self::NAMED));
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
