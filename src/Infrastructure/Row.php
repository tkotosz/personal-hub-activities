<?php

declare(strict_types=1);

namespace App\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;
use function Safe\preg_match;

/** Reads typed values out of a database row, refusing what the table should never hold. */
final class Row
{
    private function __construct()
    {
    }

    /** @param array<string, mixed> $row */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if (!is_string($value)) {
            throw new RuntimeException(sprintf('Column %s is not text.', $column));
        }

        return $value;
    }

    /** @param array<string, mixed> $row */
    public static function nullableString(array $row, string $column): ?string
    {
        return ($row[$column] ?? null) === null ? null : self::string($row, $column);
    }

    /** @param array<string, mixed> $row */
    public static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }
        throw new RuntimeException(sprintf('Column %s is not a whole number.', $column));
    }

    /** @param array<string, mixed> $row */
    public static function float(array $row, string $column): float
    {
        $value = $row[$column] ?? null;
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (float) $value;
        }
        throw new RuntimeException(sprintf('Column %s is not a number.', $column));
    }

    /** @param array<string, mixed> $row */
    public static function nullableFloat(array $row, string $column): ?float
    {
        return ($row[$column] ?? null) === null ? null : self::float($row, $column);
    }

    /** @param array<string, mixed> $row */
    public static function bool(array $row, string $column): bool
    {
        $value = $row[$column] ?? null;
        if (!is_bool($value)) {
            throw new RuntimeException(sprintf('Column %s is not true or false.', $column));
        }

        return $value;
    }

    /**
     * A JSON list of texts.
     *
     * @param array<string, mixed> $row
     * @return ?list<string>
     */
    public static function nullableTexts(array $row, string $column): ?array
    {
        $json = self::nullableString($row, $column);
        if ($json === null) {
            return null;
        }
        try {
            $texts = json_decode($json, true);
        } catch (JsonException $e) {
            throw new RuntimeException(sprintf('Column %s is not JSON.', $column), 0, $e);
        }
        $read = [];
        foreach (is_array($texts) ? $texts : [] as $text) {
            if (!is_string($text)) {
                throw new RuntimeException(sprintf('Column %s holds something that is not text.', $column));
            }
            $read[] = $text;
        }

        return $read;
    }

    /** @param array<string, mixed> $row */
    public static function time(array $row, string $column): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable(self::string($row, $column))->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception $e) {
            throw new RuntimeException(sprintf('Column %s is not a time.', $column), 0, $e);
        }
    }

    /** @param array<string, mixed> $row */
    public static function nullableTime(array $row, string $column): ?DateTimeImmutable
    {
        return ($row[$column] ?? null) === null ? null : self::time($row, $column);
    }
}
