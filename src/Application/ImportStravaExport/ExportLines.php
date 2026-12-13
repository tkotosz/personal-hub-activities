<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityFileReader;
use App\Domain\Recording;
use App\Domain\StravaExport;
use App\Domain\StravaExportRow;
use App\Domain\UnreadableFile;

use function Safe\preg_match;

/** Reads a Strava export's line: its FIT file, and the activity the hub already has for it. */
final readonly class ExportLines
{
    public function __construct(
        private Activities $activities,
        private ActivityFileReader $reader,
    ) {
    }

    /**
     * The line's FIT file, unpacked, and what it recorded; null for a line without a FIT file or
     * with one that cannot be read.
     *
     * @return array{string, Recording}|null
     */
    public function fitFile(StravaExport $export, StravaExportRow $row): ?array
    {
        $fileName = $row->fileName;
        if ($fileName === null || preg_match('/\.fit(\.gz)?$/i', $fileName) !== 1) {
            return null;
        }
        $contents = $export->file($fileName);
        if ($contents === null) {
            return null;
        }
        try {
            $contents = $this->reader->plain($contents);

            return [$contents, $this->reader->read($contents)];
        } catch (UnreadableFile) {
            return null;
        }
    }

    /**
     * The activity the hub already has for this line. Strava's "Activity Date" can be minutes off
     * the recording's own start (seen 2 to 9 minutes on long rides and ski days), so the FIT
     * file's start comes first; the export's date only for a line without a readable FIT file,
     * or when nothing starts near the file's time. The sport is not compared: Strava and Garmin
     * name the same sport differently, and two activities do not start within two minutes.
     *
     * @param array{string, Recording}|null $file
     */
    public function known(StravaExportRow $row, ?array $file): ?Activity
    {
        $recordedStart = $file[1]->startedAt ?? null;
        if ($recordedStart !== null) {
            $known = $this->activities->startedNear($recordedStart, Activity::SAME_START_SECONDS);
            if ($known !== null) {
                return $known;
            }
        }

        return $this->activities->startedNear($row->startedAt, Activity::SAME_START_SECONDS);
    }
}
