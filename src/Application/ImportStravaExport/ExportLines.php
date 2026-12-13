<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport;

use App\Application\ImportStravaExport\Data\ExportFile;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityFileReader;
use App\Domain\StravaExport;
use App\Domain\StravaExportRow;
use App\Domain\UnreadableFile;

use function Safe\preg_match;

/**
 * Reads a Strava export's line: its activity file (FIT, GPX or TCX), and the activity the hub
 * already has for it.
 */
final readonly class ExportLines
{
    public function __construct(
        private Activities $activities,
        private ActivityFileReader $reader,
    ) {
    }

    /**
     * The line's activity file, unpacked, with its format and what it recorded; null for a line
     * without one or with one that cannot be read.
     */
    public function activityFile(StravaExport $export, StravaExportRow $row): ?ExportFile
    {
        $fileName = $row->fileName;
        if ($fileName === null || preg_match('/\.(fit|gpx|tcx)(\.gz)?$/i', $fileName) !== 1) {
            return null;
        }
        $contents = $export->file($fileName);
        if ($contents === null) {
            return null;
        }
        try {
            $contents = $this->reader->plain($contents);

            return new ExportFile($contents, $this->reader->formatOf($contents), $this->reader->read($contents));
        } catch (UnreadableFile) {
            return null;
        }
    }

    /**
     * The activity the hub already has for this line. Strava's "Activity Date" can be minutes off
     * the recording's own start (seen 2 to 9 minutes on long rides and ski days), so the file's
     * start comes first; the export's date only for a line without a readable file, or when
     * nothing starts near the file's time. The sport is not compared: Strava and Garmin
     * name the same sport differently, and two activities do not start within two minutes.
     */
    public function known(StravaExportRow $row, ?ExportFile $file): ?Activity
    {
        $recordedStart = $file?->recording->startedAt;
        if ($recordedStart !== null) {
            $known = $this->activities->startedNear($recordedStart, Activity::SAME_START_SECONDS);
            if ($known !== null) {
                return $known;
            }
        }

        return $this->activities->startedNear($row->startedAt, Activity::SAME_START_SECONDS);
    }
}
