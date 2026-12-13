<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Reads an original activity file (FIT). */
interface ActivityFileReader
{
    /** @throws UnreadableFile */
    public function read(string $contents): Recording;

    /**
     * The file as plain FIT bytes: unpacked when it came gzip-compressed (Strava exports keep
     * most files as `.fit.gz`), so every reader of the stored file gets a FIT file.
     *
     * @throws UnreadableFile
     */
    public function plain(string $contents): string;

    /**
     * When an activity file's recording started (its `file_id` creation time), read from the
     * start of the file only; null for a FIT file that is not an activity (a Garmin export holds
     * monitoring, settings and other files too).
     *
     * @throws UnreadableFile
     */
    public function startOf(string $contents): ?DateTimeImmutable;
}
