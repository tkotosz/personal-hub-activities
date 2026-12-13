<?php

declare(strict_types=1);

namespace App\Domain;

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
}
