<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\UnreadableFile;
use Safe\Exceptions\ZlibException;

use function Safe\gzdecode;

/** Activity files as stored or exported: gzip-compressed (`.fit.gz`, `.gpx.gz`) or plain. */
final class Gzip
{
    private function __construct()
    {
    }

    /** The contents unpacked when they are gzip (they start with its magic bytes), else as they are. */
    public static function unpacked(string $contents): string
    {
        if (!str_starts_with($contents, "\x1f\x8b")) {
            return $contents;
        }
        try {
            return gzdecode($contents);
        } catch (ZlibException $e) {
            throw new UnreadableFile('A damaged .gz file.', 0, $e);
        }
    }
}
