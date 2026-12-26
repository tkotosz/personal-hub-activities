<?php

declare(strict_types=1);

namespace App\Application\FindEnds;

use App\Application\FindEnds\Data\EndsReport;
use App\Domain\Activities;
use App\Domain\ActivityEnds;
use App\Domain\ActivityFileReader;
use App\Domain\ActivityFiles;
use App\Domain\ActivityId;
use App\Domain\Route;
use App\Domain\Track;
use App\Domain\TrackEnds;
use App\Domain\UnreadableFile;
use RuntimeException;

/**
 * Reads where each activity started and ended, and its route, from its original file, once, so a
 * list of all the activities can say it without reading their files. Newest first, every sport. An
 * activity without positions (indoors), or with a file that cannot be read, has none.
 */
final readonly class FindEnds
{
    public const int BATCH = 25;

    public function __construct(
        private ActivityEnds $ends,
        private Activities $activities,
        private ActivityFiles $files,
        private ActivityFileReader $reader,
    ) {
    }

    public function run(int $limit = self::BATCH): EndsReport
    {
        $found = $without = 0;
        $due = $this->ends->due($limit);
        foreach ($due as $id) {
            try {
                $track = $this->trackOf($id);
            } catch (RuntimeException $e) {
                // the files do not answer: the next run starts here again
                return new EndsReport($found, $without, false, $e->getMessage());
            }
            $ends = TrackEnds::of($track);
            $this->ends->record($id, $ends, Route::of($track));
            $ends === null ? $without++ : $found++;
        }

        return new EndsReport($found, $without, count($due) === $limit, null);
    }

    /** Empty when there is none that can be read. */
    private function trackOf(ActivityId $id): Track
    {
        $path = $this->activities->get($id)?->filePath;
        if ($path === null) {
            return new Track([]);
        }
        $contents = $this->files->read($path);
        try {
            return $this->reader->read($contents)->track;
        } catch (UnreadableFile) {
            return new Track([]);
        }
    }
}
