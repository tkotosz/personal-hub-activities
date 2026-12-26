<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Position;

/** Places as the features write them: latitude and longitude with three decimals. */
final class Places
{
    private function __construct()
    {
    }

    public static function of(Position $position): string
    {
        return sprintf('%.3f,%.3f', $position->latitude, $position->longitude);
    }

    /**
     * The corners of a route, its lines with a bar between them.
     *
     * @param list<string> $lines Google's encoded polylines, read back here
     */
    public static function ofRoute(array $lines): string
    {
        return implode(' | ', array_map(self::ofLine(...), $lines));
    }

    private static function ofLine(string $line): string
    {
        $numbers = [];
        $bits = $shift = 0;
        foreach (str_split($line) as $character) {
            $value = ord($character) - 63;
            $bits |= ($value & 0x1F) << $shift;
            $shift += 5;
            if ($value < 0x20) {
                $numbers[] = ($bits & 1) === 1 ? ~($bits >> 1) : $bits >> 1;
                $bits = $shift = 0;
            }
        }
        $places = [];
        $latitude = $longitude = 0;
        foreach (array_chunk($numbers, 2) as $step) {
            $latitude += $step[0];
            $longitude += $step[1] ?? 0;
            $places[] = self::of(Position::fromTrusted($latitude / 100_000, $longitude / 100_000));
        }

        return implode('; ', $places);
    }
}
