<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport;

use App\Application\ImportStravaExport\Data\ImportReport;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityFileReader;
use App\Domain\ActivityFiles;
use App\Domain\ActivitySource;
use App\Domain\Events;
use App\Domain\Sport;
use App\Domain\StravaExport;
use App\Domain\StravaExportRow;
use App\Domain\StravaExports;
use App\Domain\TitlePushes;
use App\Domain\Transaction;
use App\Domain\UnreadableFile;
use DateTimeZone;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * Takes the names and descriptions from the owner's Strava export (their own data, not Strava's
 * API) for the activities the hub already has, matched by start time, and adds the ones it does
 * not have from the export's FIT files.
 *
 * A name is taken only while the activity still has the name it got from Garmin: an export is old
 * history and must not undo a rename made since (Activity::namedByExport()).
 */
final readonly class ImportStravaExport
{
    /** Two recordings of one activity start within this many seconds of each other. */
    public const int SAME_START_SECONDS = 120;

    public function __construct(
        private StravaExports $exports,
        private Activities $activities,
        private ActivityFiles $files,
        private ActivityFileReader $reader,
        private TitlePushes $pushes,
        private TitleTargets $targets,
        private Events $events,
        private Transaction $transaction,
    ) {
    }

    public function run(string $path): ImportReport
    {
        try {
            $export = $this->exports->open($path);
        } catch (UnreadableFile $e) {
            return new ImportReport(0, 0, 0, $e->getMessage());
        }
        $named = $added = $skipped = 0;
        try {
            foreach ($export->rows() as $row) {
                $known = $this->activities->startedNear($row->startedAt, self::SAME_START_SECONDS);
                $result = $known !== null ? $this->name($known, $row) : $this->add($export, $row);
                $named += $result === 'named' ? 1 : 0;
                $added += $result === 'added' ? 1 : 0;
                $skipped += $result === 'skipped' ? 1 : 0;
            }
        } finally {
            $export->close();
        }

        return new ImportReport($named, $added, $skipped, null);
    }

    private function name(Activity $known, StravaExportRow $row): string
    {
        [$named, $changed] = $known->namedByExport($row->name, $row->description);
        if (!$changed) {
            return 'skipped';
        }
        $this->transaction->run(function () use ($named): void {
            $this->activities->update($named);
            $this->targets->oweAll($this->pushes, $named->id);
            $this->events->record('activities.activity.renamed', $named->id, ['id' => $named->id->asString()]);
        });

        return 'named';
    }

    private function add(StravaExport $export, StravaExportRow $row): string
    {
        $fileName = $row->fileName;
        if ($fileName === null || preg_match('/\.fit(\.gz)?$/i', $fileName) !== 1) {
            return 'skipped';
        }
        $contents = $export->file($fileName);
        if ($contents === null) {
            return 'skipped';
        }
        try {
            $contents = $this->reader->plain($contents);
            $recording = $this->reader->read($contents);
        } catch (UnreadableFile) {
            return 'skipped';
        }
        $startedAt = $recording->startedAt ?? $row->startedAt;
        $sport = $recording->sport ?? Sport::other();
        $start = $startedAt->setTimezone(new DateTimeZone('UTC'));
        $path = sprintf(
            'activities/%s/%s-%s-strava-%s.fit',
            $start->format('Y'),
            $start->format('Ymd\THis\Z'),
            $sport->asString(),
            preg_replace('/[^0-9A-Za-z]/', '', $row->stravaId),
        );
        $this->files->write($path, $contents);
        $activity = new Activity(
            $this->activities->nextId($startedAt),
            ActivitySource::StravaExport,
            null,
            $sport,
            $startedAt,
            $recording->durationSeconds ?? 0,
            $recording->distanceMeters ?? 0.0,
            $recording->elevationGainMeters,
            $row->name,
            $row->description,
            null,
            null,
            $path,
        );
        $this->transaction->run(function () use ($activity): void {
            $this->activities->add($activity);
            $this->events->record('activities.activity.imported', $activity->id, [
                'id' => $activity->id->asString(),
                'path' => $activity->filePath,
            ]);
        });

        return 'added';
    }
}
