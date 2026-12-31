<?php

declare(strict_types=1);

namespace App\Application\GetTrack;

use App\Application\GetTrack\Error\NoTrack;
use App\Domain\Activities;
use App\Domain\ActivityFileReader;
use App\Domain\ActivityFiles;
use App\Domain\ActivityId;
use App\Domain\InvalidValue;
use App\Domain\Track;
use RuntimeException;

/**
 * An activity's recorded points, read from its original file (kept in files; the adapter keeps a
 * local copy, so Drive is asked once), at most `maxPoints` of them.
 */
final readonly class GetTrack
{
    /** Over 16 hours at a point a second. They take some 100 MB; a request has 256 (memory_limit in the Dockerfile). */
    public const int MAX_POINTS = 60_000;

    public function __construct(
        private Activities $activities,
        private ActivityFiles $files,
        private ActivityFileReader $reader,
    ) {
    }

    public function run(string $id, int $maxPoints): Track|NoTrack
    {
        $activityId = ActivityId::from($id);
        $activity = $activityId instanceof InvalidValue ? null : $this->activities->get($activityId);
        if ($activity === null) {
            return new NoTrack('No activity with this id.');
        }
        if ($activity->filePath === null) {
            return new NoTrack('The activity has no file (a manual entry).');
        }
        // UnreadableFile is a RuntimeException too.
        try {
            $recording = $this->reader->read($this->files->read($activity->filePath));
        } catch (RuntimeException $e) {
            return new NoTrack('The activity file cannot be read: ' . $e->getMessage());
        }

        return $recording->track->thinnedTo(max(1, min($maxPoints, self::MAX_POINTS)));
    }
}
