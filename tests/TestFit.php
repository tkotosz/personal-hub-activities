<?php

declare(strict_types=1);

namespace App\Tests;

use DateTimeImmutable;

/**
 * Builds small FIT files for tests: a session message and record messages, written as the FIT
 * protocol lays them out (no CRC: the reader does not check it).
 */
final class TestFit
{
    private const int FIT_EPOCH = 631065600;

    private function __construct()
    {
    }

    /**
     * @param list<array{time: string, lat?: float, lon?: float, alt?: float, hr?: int}> $points
     */
    public static function of(
        int $sport,
        string $start,
        int $seconds,
        float $meters,
        int $ascent,
        array $points,
        bool $compressTimes = false,
        ?int $subSport = null,
    ): string {
        $records = '';
        // definition, local 0: session (18): start_time(2) uint32, sport(5) enum, total_elapsed_time(7) uint32,
        // total_distance(9) uint32, total_ascent(22) uint16, sub_sport(6) enum
        $records .= "\x40" . "\x00\x00" . pack('v', 18) . "\x06"
            . "\x02\x04\x86" . "\x05\x01\x00" . "\x07\x04\x86" . "\x09\x04\x86" . "\x16\x02\x84"
            . "\x06\x01\x00";
        $records .= "\x00" . pack('V', self::fit($start)) . pack('C', $sport) . pack('V', $seconds * 1000)
            . pack('V', (int) round($meters * 100)) . pack('v', $ascent)
            . pack('C', $subSport ?? 0xFF);
        // definition, local 1: record (20): timestamp(253) uint32, position_lat(0) sint32, position_long(1) sint32,
        // enhanced_altitude(78) uint32, heart_rate(3) uint8
        $records .= "\x41" . "\x00\x00" . pack('v', 20) . "\x05"
            . "\xFD\x04\x86" . "\x00\x04\x85" . "\x01\x04\x85" . "\x4E\x04\x86" . "\x03\x01\x02";
        // definition, local 2: record without timestamp, for compressed-timestamp headers
        $records .= "\x42" . "\x00\x00" . pack('v', 20) . "\x02" . "\x00\x04\x85" . "\x01\x04\x85";
        foreach ($points as $i => $point) {
            if ($compressTimes && $i > 0) {
                $records .= pack('C', 0x80 | (2 << 5) | (self::fit($point['time']) & 0x1F))
                    . pack('V', self::semicircles($point['lat'] ?? null)) . pack(
                        'V',
                        self::semicircles($point['lon'] ?? null),
                    );
                continue;
            }
            $records .= "\x01" . pack('V', self::fit($point['time']))
                . pack('V', self::semicircles($point['lat'] ?? null))
                . pack('V', self::semicircles($point['lon'] ?? null))
                . pack('V', isset($point['alt']) ? (int) round(($point['alt'] + 500) * 5) : 0xFFFFFFFF)
                . pack('C', $point['hr'] ?? 0xFF);
        }

        return "\x0E\x10" . pack('v', 2190) . pack('V', strlen($records)) . '.FIT' . "\x00\x00" . $records . "\x00\x00";
    }

    /**
     * The same file with a `file_id` message first, as every FIT file a device writes has: its
     * type (4: an activity; 32: monitoring, …) and when it was created.
     */
    public static function withFileId(string $fit, string $created, int $type = 4): string
    {
        // definition, local 3: file_id (0): type(0) enum, time_created(4) uint32
        $fileId = "\x43" . "\x00\x00" . pack('v', 0) . "\x02" . "\x00\x01\x00" . "\x04\x04\x86"
            . "\x03" . pack('C', $type) . pack('V', self::fit($created));
        $records = $fileId . substr($fit, 14, -2);

        return substr($fit, 0, 4) . pack('V', strlen($records)) . '.FIT' . "\x00\x00" . $records . "\x00\x00";
    }

    private static function fit(string $time): int
    {
        return new DateTimeImmutable($time)->getTimestamp() - self::FIT_EPOCH;
    }

    private static function semicircles(?float $degrees): int
    {
        if ($degrees === null) {
            return 0x7FFFFFFF;
        }
        $value = (int) round($degrees * 2147483648 / 180);

        return $value < 0 ? $value + 4294967296 : $value;
    }
}
