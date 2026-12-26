<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A line as one short string: Google's encoded polyline algorithm with 5 decimals (about a meter),
 * latitude first. Map libraries read it.
 */
final class EncodedLine
{
    private const int UNITS_PER_DEGREE = 100_000;

    private function __construct()
    {
    }

    /** @param list<array{float, float}> $line latitudes and longitudes, in degrees */
    public static function of(array $line): string
    {
        $encoded = '';
        $previous = [0, 0];
        foreach ($line as [$latitude, $longitude]) {
            $here = [
                (int) round($latitude * self::UNITS_PER_DEGREE),
                (int) round($longitude * self::UNITS_PER_DEGREE),
            ];
            $encoded .= self::number($here[0] - $previous[0]) . self::number($here[1] - $previous[1]);
            $previous = $here;
        }

        return $encoded;
    }

    /** Five bits a character, the lowest first; the sign is in the lowest bit of all. */
    private static function number(int $number): string
    {
        $bits = $number < 0 ? ~($number << 1) : $number << 1;
        $characters = '';
        while ($bits >= 0x20) {
            $characters .= chr((0x20 | ($bits & 0x1F)) + 63);
            $bits >>= 5;
        }

        return $characters . chr(($bits & 0x1F) + 63);
    }
}
