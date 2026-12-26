<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A line with fewer corners, none of the left out ones farther from it than a tolerance (the
 * algorithm of Ramer, Douglas and Peucker). Its two ends always stay, so lines that met still meet.
 */
final class SimplerLine
{
    private const float METERS_PER_DEGREE = 111_195.0;

    private function __construct()
    {
    }

    /**
     * @param list<array{float, float}> $line latitudes and longitudes, in degrees
     * @return list<array{float, float}>
     */
    public static function of(array $line, float $toleranceMeters): array
    {
        $count = count($line);
        if ($count < 3) {
            return $line;
        }
        // On a flat map in meters, exact enough for the border of a town and the route of a day.
        $eastward = self::METERS_PER_DEGREE * cos(deg2rad($line[0][0]));
        $kept = [0 => true, $count - 1 => true];
        $parts = [[0, $count - 1]];
        while ($parts !== []) {
            [$first, $last] = array_pop($parts);
            [$latitude, $longitude] = $line[$first];
            $dx = ($line[$last][1] - $longitude) * $eastward;
            $dy = ($line[$last][0] - $latitude) * self::METERS_PER_DEGREE;
            $squared = $dx * $dx + $dy * $dy;
            $farthest = 0;
            $most = $toleranceMeters * $toleranceMeters;
            for ($i = $first + 1; $i < $last; $i++) {
                $x = ($line[$i][1] - $longitude) * $eastward;
                $y = ($line[$i][0] - $latitude) * self::METERS_PER_DEGREE;
                $share = $squared > 0.0 ? max(0.0, min(1.0, ($x * $dx + $y * $dy) / $squared)) : 0.0;
                $x -= $share * $dx;
                $y -= $share * $dy;
                $distance = $x * $x + $y * $y;
                if ($distance > $most) {
                    $most = $distance;
                    $farthest = $i;
                }
            }
            if ($farthest > 0) {
                $kept[$farthest] = true;
                $parts[] = [$first, $farthest];
                $parts[] = [$farthest, $last];
            }
        }
        ksort($kept);

        return array_map(static fn (int $i): array => $line[$i], array_keys($kept));
    }
}
