<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ActivityTotals\ReadModel\Totals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\ActivityTotals\ReadModel\TotalsRow;
use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Domain\Activity;
use DateTimeZone;

final readonly class InMemoryTotals implements Totals
{
    public function __construct(private InMemoryActivities $activities)
    {
    }

    public function totals(ActivityFilter $filter, TotalsGroup $group): array
    {
        // keyed by group; PHP makes a key like "2026" an int, so keys are cast back below
        /** @var array<array-key, array{int, float, int, float}> $sums */
        $sums = [];
        foreach ($this->activities->all() as $activity) {
            if (!InMemoryFilter::matches($activity, $filter)) {
                continue;
            }
            $key = self::key($activity, $group);
            [$count, $distance, $duration, $elevation] = $sums[$key] ?? [0, 0.0, 0, 0.0];
            $sums[$key] = [
                $count + 1,
                $distance + $activity->distanceMeters,
                $duration + $activity->durationSeconds,
                $elevation + ($activity->elevationGainMeters ?? 0.0),
            ];
        }
        $group === TotalsGroup::Sport ? ksort($sums) : krsort($sums);
        $rows = [];
        foreach ($sums as $key => [$count, $distance, $duration, $elevation]) {
            $rows[] = new TotalsRow((string) $key, $count, $distance, $duration, $elevation);
        }

        return $rows;
    }

    public static function key(Activity $activity, TotalsGroup $group): string
    {
        $start = $activity->startedAt->setTimezone(new DateTimeZone('UTC'));

        return match ($group) {
            TotalsGroup::Year => $start->format('Y'),
            TotalsGroup::Month => $start->format('Y-m'),
            TotalsGroup::Week => $start->format('o-\WW'),
            TotalsGroup::Sport => $activity->sport->asString(),
            TotalsGroup::All => 'all',
        };
    }
}
