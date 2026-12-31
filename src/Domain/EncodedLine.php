<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A line as one short string: Google's encoded polyline algorithm, latitude first, with 5 decimals
 * (about a meter) unless fewer are enough. Map libraries read it.
 */
final class EncodedLine
{
    private const int DECIMALS = 5;

    private function __construct()
    {
    }

    /** @param list<array{float, float}> $line latitudes and longitudes, in degrees */
    public static function of(array $line, int $decimals = self::DECIMALS): string
    {
        $unitsPerDegree = 10 ** $decimals;
        $encoded = '';
        $previous = [0, 0];
        foreach ($line as [$latitude, $longitude]) {
            $here = [
                (int) round($latitude * $unitsPerDegree),
                (int) round($longitude * $unitsPerDegree),
            ];
            $encoded .= self::number($here[0] - $previous[0]) . self::number($here[1] - $previous[1]);
            $previous = $here;
        }

        return $encoded;
    }

    /**
     * @param string $encoded as `of()` writes it, with 5 decimals
     * @return list<array{float, float}> latitudes and longitudes, in degrees
     */
    public static function read(string $encoded): array
    {
        $unitsPerDegree = 10.0 ** self::DECIMALS;
        $line = [];
        $here = [0, 0];
        $axis = $bits = $shift = 0;
        for ($i = 0, $length = strlen($encoded); $i < $length; $i++) {
            $value = ord($encoded[$i]) - 63;
            $bits |= ($value & 0x1F) << $shift;
            $shift += 5;
            if ($value >= 0x20) {
                continue;
            }
            $here[$axis] += ($bits & 1) === 1 ? ~($bits >> 1) : $bits >> 1;
            if ($axis === 1) {
                $line[] = [$here[0] / $unitsPerDegree, $here[1] / $unitsPerDegree];
            }
            $axis = 1 - $axis;
            $bits = $shift = 0;
        }

        return $line;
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
