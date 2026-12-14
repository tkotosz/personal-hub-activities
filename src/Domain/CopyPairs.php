<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Pairs activities with copies on a target by start time: every activity and copy that started
 * within the window of each other is a possible pair; the closest pairs are taken first, and each
 * activity and each copy is used once. A tie goes to the earlier activity, then the lower copy id,
 * so the outcome never depends on the order of the lists.
 */
final readonly class CopyPairs
{
    private function __construct()
    {
    }

    /**
     * @param list<Activity> $activities
     * @param list<ListedCopy> $copies
     * @return list<array{Activity, ListedCopy}>
     */
    public static function closestFirst(array $activities, array $copies, int $withinSeconds): array
    {
        $candidates = [];
        foreach ($activities as $a => $activity) {
            $start = $activity->startedAt->getTimestamp();
            foreach ($copies as $c => $copy) {
                $gap = abs($copy->startedAt->getTimestamp() - $start);
                if ($gap <= $withinSeconds) {
                    $candidates[] = [$gap, $start, $copy->externalId, $a, $c];
                }
            }
        }
        usort($candidates, static fn (array $x, array $y): int => [$x[0], $x[1], $x[2]] <=> [$y[0], $y[1], $y[2]]);

        $pairs = $usedActivities = $usedCopies = [];
        foreach ($candidates as [, , , $a, $c]) {
            if (isset($usedActivities[$a]) || isset($usedCopies[$c])) {
                continue;
            }
            $usedActivities[$a] = $usedCopies[$c] = true;
            $pairs[] = [$activities[$a], $copies[$c]];
        }

        return $pairs;
    }
}
