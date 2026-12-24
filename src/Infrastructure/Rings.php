<?php

declare(strict_types=1);

namespace App\Infrastructure;

use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;

/** Reads the rings of an outline out of a JSON column. */
final class Rings
{
    private function __construct()
    {
    }

    /** @return list<list<float>> */
    public static function read(string $json): array
    {
        try {
            $rings = json_decode($json, true);
        } catch (JsonException $e) {
            throw new RuntimeException('The outline is not JSON.', 0, $e);
        }
        $read = [];
        foreach (is_array($rings) ? $rings : [] as $ring) {
            $numbers = [];
            foreach (is_array($ring) ? $ring : [] as $number) {
                if (!is_int($number) && !is_float($number)) {
                    throw new RuntimeException('The outline holds something that is not a number.');
                }
                $numbers[] = (float) $number;
            }
            $read[] = $numbers;
        }

        return $read;
    }
}
