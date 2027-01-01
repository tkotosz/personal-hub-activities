<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityFileFormat;
use App\Domain\ActivityFileReader;
use App\Domain\Recording;
use App\Domain\Sport;
use App\Domain\Track;
use App\Domain\TrackPoint;
use App\Domain\UnreadableFile;
use DateTimeImmutable;
use DateTimeZone;

use function Safe\unpack;

/**
 * Reads a FIT file (Garmin's Flexible and Interoperable Data Transfer format): the `session`
 * message (sport, whether it was virtual, start, time, distance, climbing) and the `record` messages (the track).
 * Developer fields and every other message are skipped. Gzipped files (`.fit.gz` from a Strava
 * export) are unpacked first.
 *
 * The layout: a header (12 or 14 bytes, ".FIT" at byte 8), then records. A record starts with a
 * header byte: a definition message tells the layout (fields, sizes, byte order) of a local
 * message type; a data message carries values in that layout; a compressed-timestamp header
 * carries a data message whose time is an offset from the last full timestamp.
 *
 * @phpstan-type Definition array{global: int, bigEndian: bool, fields: list<array{int, int, int}>, devSize: int}
 */
final class FitFileReader implements ActivityFileReader
{
    /** Seconds between 1970-01-01 and FIT's epoch, 1989-12-31T00:00:00Z. */
    private const int FIT_EPOCH = 631065600;
    private const int MESSAGE_FILE_ID = 0;
    private const int MESSAGE_SESSION = 18;
    /** `file_id.type`: an activity (others: settings, monitoring, …). */
    private const int FILE_TYPE_ACTIVITY = 4;
    private const int MESSAGE_RECORD = 20;
    private const int FIELD_TIMESTAMP = 253;
    /** `session.sub_sport`: on the roads of a game. */
    private const int SUB_SPORT_VIRTUAL = 58;
    private const float SEMICIRCLE_DEGREES = 180 / 2147483648;

    /** FIT's sport enumeration, the values a session names; others read as `other`. */
    private const array SPORTS = [
        0 => 'generic', 1 => 'running', 2 => 'cycling', 3 => 'transition', 4 => 'fitness_equipment',
        5 => 'swimming', 6 => 'basketball', 7 => 'soccer', 8 => 'tennis', 9 => 'american_football',
        10 => 'training', 11 => 'walking', 12 => 'cross_country_skiing', 13 => 'alpine_skiing',
        14 => 'snowboarding', 15 => 'rowing', 16 => 'mountaineering', 17 => 'hiking', 18 => 'multisport',
        19 => 'paddling', 20 => 'flying', 21 => 'e_biking', 22 => 'motorcycling', 23 => 'boating',
        24 => 'driving', 25 => 'golf', 26 => 'hang_gliding', 27 => 'horseback_riding', 28 => 'hunting',
        29 => 'fishing', 30 => 'inline_skating', 31 => 'rock_climbing', 32 => 'sailing', 33 => 'ice_skating',
        34 => 'sky_diving', 35 => 'snowshoeing', 36 => 'snowmobiling', 37 => 'stand_up_paddleboarding',
        38 => 'surfing', 39 => 'wakeboarding', 40 => 'water_skiing', 41 => 'kayaking', 42 => 'rafting',
        43 => 'windsurfing', 44 => 'kitesurfing', 45 => 'tactical', 46 => 'jumpmaster', 47 => 'boxing',
        48 => 'floor_climbing', 53 => 'diving',
    ];

    /** Base type number => [size in bytes, unpack code (little endian), invalid value, signed]. */
    private const array TYPES = [
        0x00 => [1, 'C', 0xFF], 0x01 => [1, 'c', 0x7F], 0x02 => [1, 'C', 0xFF],
        0x83 => [2, 's', 0x7FFF], 0x84 => [2, 'v', 0xFFFF], 0x85 => [4, 'l', 0x7FFFFFFF],
        0x86 => [4, 'V', 0xFFFFFFFF], 0x0A => [1, 'C', 0x00], 0x8B => [2, 'v', 0x0000],
        0x8C => [4, 'V', 0x00000000],
    ];

    public function read(string $contents): Recording
    {
        $contents = Gzip::unpacked($contents);
        $length = strlen($contents);
        if (!self::isFit($contents)) {
            throw new UnreadableFile('Not a FIT file.');
        }
        $headerSize = ord($contents[0]);
        $dataSize = self::u32le($contents, 4);
        $end = min($length, $headerSize + $dataSize);

        /** @var array<int, Definition> $definitions */
        $definitions = [];
        $lastTimestamp = null;
        $points = [];
        $session = null;
        $offset = $headerSize;
        while ($offset < $end) {
            $header = ord($contents[$offset++]);
            if (($header & 0x80) !== 0) {
                // compressed timestamp header: a data message of local type 0-3
                $local = ($header >> 5) & 0x03;
                $timeOffset = $header & 0x1F;
                if ($lastTimestamp !== null) {
                    $lastTimestamp = ($lastTimestamp & ~0x1F) + $timeOffset
                        + ($timeOffset < ($lastTimestamp & 0x1F) ? 0x20 : 0);
                }
                [$values, $offset] = self::data($contents, $offset, $definitions[$local] ?? null);
                $values[self::FIELD_TIMESTAMP] ??= $lastTimestamp;
            } elseif (($header & 0x40) !== 0) {
                [$definitions[$header & 0x0F], $offset] = self::definition($contents, $offset, ($header & 0x20) !== 0);
                continue;
            } else {
                $local = $header & 0x0F;
                [$values, $offset] = self::data($contents, $offset, $definitions[$local] ?? null);
            }
            $definition = $definitions[$local];
            if (is_int($values[self::FIELD_TIMESTAMP] ?? null)) {
                $lastTimestamp = $values[self::FIELD_TIMESTAMP];
            }
            if ($definition['global'] === self::MESSAGE_RECORD) {
                $point = self::point($values);
                if ($point !== null) {
                    $points[] = $point;
                }
            } elseif ($definition['global'] === self::MESSAGE_SESSION && $session === null) {
                $session = $values;
            }
        }

        return new Recording(
            self::sport($session[5] ?? null, $session[6] ?? null),
            is_int($session[2] ?? null) ? self::time($session[2]) : ($points[0]->time ?? null),
            is_int($session[7] ?? null) ? (int) round($session[7] / 1000) : null,
            is_int($session[9] ?? null) ? $session[9] / 100 : null,
            is_int($session[22] ?? null) ? (float) $session[22] : null,
            new Track($points),
        );
    }

    /** A virtual one under Garmin's own name for it, where it has one. */
    private static function sport(?int $sport, ?int $subSport): ?Sport
    {
        $name = $sport === null ? null : self::SPORTS[$sport] ?? 'other';
        if ($subSport === self::SUB_SPORT_VIRTUAL) {
            return Sport::virtual(match ($name) {
                'cycling', 'e_biking' => 'ride',
                'running' => 'run',
                default => $name ?? '',
            });
        }

        return $name === null ? null : Sport::fromTrusted($name);
    }

    public function startOf(string $contents): ?DateTimeImmutable
    {
        $contents = Gzip::unpacked($contents);
        if (!self::isFit($contents)) {
            throw new UnreadableFile('Not a FIT file.');
        }
        // `file_id` is the first data message: its type says what the file is, its time_created
        // when the recording started
        $definitions = [];
        $offset = ord($contents[0]);
        for ($message = 0; $message < 8 && $offset < strlen($contents); $message++) {
            $header = ord($contents[$offset++]);
            if (($header & 0x80) === 0 && ($header & 0x40) !== 0) {
                [$definitions[$header & 0x0F], $offset] = self::definition($contents, $offset, ($header & 0x20) !== 0);
                continue;
            }
            $definition = $definitions[$header & (($header & 0x80) !== 0 ? 0x03 : 0x0F)] ?? null;
            [$values, $offset] = self::data($contents, $offset, $definition);
            if ($definition === null || $definition['global'] !== self::MESSAGE_FILE_ID) {
                return null;
            }

            return ($values[0] ?? null) === self::FILE_TYPE_ACTIVITY && is_int($values[4] ?? null)
                ? self::time($values[4])
                : null;
        }

        return null;
    }

    /**
     * @return array{Definition, int}
     */
    private static function definition(string $bytes, int $offset, bool $hasDeveloperFields): array
    {
        self::need($bytes, $offset, 5);
        $bigEndian = ord($bytes[$offset + 1]) === 1;
        $global = $bigEndian ? self::u16be($bytes, $offset + 2) : self::u16le($bytes, $offset + 2);
        $count = ord($bytes[$offset + 4]);
        $offset += 5;
        self::need($bytes, $offset, $count * 3);
        $fields = [];
        for ($i = 0; $i < $count; $i++) {
            $fields[] = [ord($bytes[$offset]), ord($bytes[$offset + 1]), ord($bytes[$offset + 2])];
            $offset += 3;
        }
        $devSize = 0;
        if ($hasDeveloperFields) {
            self::need($bytes, $offset, 1);
            $devCount = ord($bytes[$offset++]);
            self::need($bytes, $offset, $devCount * 3);
            for ($i = 0; $i < $devCount; $i++) {
                $devSize += ord($bytes[$offset + 1]);
                $offset += 3;
            }
        }

        return [['global' => $global, 'bigEndian' => $bigEndian, 'fields' => $fields, 'devSize' => $devSize], $offset];
    }

    /**
     * @param ?Definition $definition
     * @return array{array<int, int|null>, int} the field values by field number (null when invalid), and the new offset
     */
    private static function data(string $bytes, int $offset, ?array $definition): array
    {
        if ($definition === null) {
            throw new UnreadableFile('A data message before its definition.');
        }
        $values = [];
        foreach ($definition['fields'] as [$number, $size, $baseType]) {
            self::need($bytes, $offset, $size);
            $type = self::TYPES[$baseType] ?? null;
            if ($type !== null && $type[0] === $size) {
                $raw = substr($bytes, $offset, $size);
                if ($definition['bigEndian']) {
                    $raw = strrev($raw);
                }
                $unpacked = unpack($type[1], $raw);
                $value = is_int($unpacked[1] ?? null) ? $unpacked[1] : null;
                if ($value !== null && $type[1] === 'V' && $value < 0) {
                    $value += 2 ** 32;
                }
                $values[$number] = $value === $type[2] ? null : $value;
            }
            $offset += $size;
        }
        self::need($bytes, $offset, $definition['devSize']);

        return [$values, $offset + $definition['devSize']];
    }

    /** @param array<int, int|null> $values a record message's fields */
    private static function point(array $values): ?TrackPoint
    {
        $timestamp = $values[self::FIELD_TIMESTAMP] ?? null;
        if (!is_int($timestamp)) {
            return null;
        }
        $altitude = $values[78] ?? $values[2] ?? null; // enhanced_altitude, else altitude

        return new TrackPoint(
            self::time($timestamp),
            is_int($values[0] ?? null) ? round($values[0] * self::SEMICIRCLE_DEGREES, 7) : null,
            is_int($values[1] ?? null) ? round($values[1] * self::SEMICIRCLE_DEGREES, 7) : null,
            is_int($altitude) ? round($altitude / 5 - 500, 1) : null,
            $values[3] ?? null,
            $values[7] ?? null,
            $values[4] ?? null,
        );
    }

    private static function time(int $fitTimestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . ($fitTimestamp + self::FIT_EPOCH))->setTimezone(new DateTimeZone('UTC'));
    }

    public function plain(string $contents): string
    {
        return Gzip::unpacked($contents);
    }

    public function formatOf(string $contents): ActivityFileFormat
    {
        if (!self::isFit(Gzip::unpacked($contents))) {
            throw new UnreadableFile('Not a FIT file.');
        }

        return ActivityFileFormat::Fit;
    }

    /** A FIT file's header is 12 or 14 bytes, with ".FIT" at byte 8. */
    public static function isFit(string $plain): bool
    {
        return strlen($plain) >= 12 && substr($plain, 8, 4) === '.FIT';
    }

    private static function need(string $bytes, int $offset, int $count): void
    {
        if ($offset + $count > strlen($bytes)) {
            throw new UnreadableFile('The FIT file ends in the middle of a message.');
        }
    }

    private static function u16le(string $bytes, int $offset): int
    {
        return ord($bytes[$offset]) | (ord($bytes[$offset + 1]) << 8);
    }

    private static function u16be(string $bytes, int $offset): int
    {
        return (ord($bytes[$offset]) << 8) | ord($bytes[$offset + 1]);
    }

    private static function u32le(string $bytes, int $offset): int
    {
        return self::u16le($bytes, $offset) | (self::u16le($bytes, $offset + 2) << 16);
    }
}
