<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Reads an original activity file: FIT, GPX or TCX (ActivityFileFormat), plain or gzip-compressed
 * (Strava exports keep most files as `.fit.gz`, some as `.gpx.gz`).
 */
interface ActivityFileReader
{
    /**
     * What the file recorded. Only a FIT file has a summary of its own (sport, time, distance,
     * climbing); from GPX and TCX those are null, and the track's points are all there is.
     *
     * @throws UnreadableFile
     */
    public function read(string $contents): Recording;

    /** @throws UnreadableFile when the file is none of the formats */
    public function formatOf(string $contents): ActivityFileFormat;

    /**
     * The file unpacked when it came gzip-compressed, so every reader of the stored file gets it
     * in its own format.
     *
     * @throws UnreadableFile
     */
    public function plain(string $contents): string;

    /**
     * When an activity file's recording started, read from the start of the file where the format
     * allows (a FIT file's `file_id` creation time); null for a FIT file that is not an activity (a
     * Garmin export holds monitoring, settings and other files too).
     *
     * @throws UnreadableFile
     */
    public function startOf(string $contents): ?DateTimeImmutable;
}
