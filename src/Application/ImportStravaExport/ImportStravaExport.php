<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport;

use App\Application\HubLines\HubLines;
use App\Application\ImportStravaExport\Data\ExportFile;
use App\Application\ImportStravaExport\Data\ImportReport;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityFiles;
use App\Domain\ActivitySource;
use App\Domain\Events;
use App\Domain\ExternalIds;
use App\Domain\StravaExport;
use App\Domain\StravaExportRow;
use App\Domain\StravaExports;
use App\Domain\TitlePushes;
use App\Domain\Transaction;
use App\Domain\UnreadableFile;
use DateTimeZone;

use function Safe\preg_replace;

/**
 * Takes the names and descriptions from the owner's Strava export (their own data, not Strava's
 * API) for the activities the hub already has, matched by start time, and adds the ones it does
 * not have from the export's activity files (FIT, GPX or TCX, kept in their own format).
 *
 * A name is taken only while the activity still has the name it got from Garmin: an export is old
 * history and must not undo a rename made since (Activity::namedByExport()). A name taken from the
 * export is owed to the title targets except Strava, which has it already. Each line's Strava
 * activity id is kept for the activity it matched or added (ExternalIds), for links and renames.
 * The lines the hub itself added to a description there (HubLines) are left out: they are not the
 * owner's text, and would be added a second time.
 */
final readonly class ImportStravaExport
{
    public function __construct(
        private StravaExports $exports,
        private Activities $activities,
        private ActivityFiles $files,
        private ExportLines $lines,
        private TitlePushes $pushes,
        private TitleTargets $targets,
        private Events $events,
        private Transaction $transaction,
        private ExternalIds $externalIds,
        private HubLines $hubLines,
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
                $file = $this->lines->activityFile($export, $row);
                $known = $this->lines->known($row, $file);
                $result = match (true) {
                    $known !== null => $this->name($known, $row),
                    $file !== null => $this->add($row, $file),
                    default => 'skipped',
                };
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
        $this->rememberStravaId($known, $row);
        [$named, $changed] = $known->namedByExport($row->name, $this->hubLines->withoutLines($row->description));
        if (!$changed) {
            return 'skipped';
        }
        $this->transaction->run(function () use ($named): void {
            $this->activities->update($named);
            // Strava has this name already (it came from Strava's export): only the others need it.
            $this->targets->oweAllExcept($this->pushes, $named, TitleTargets::STRAVA);
            $this->events->record('activities.activity.renamed', $named->id, ['id' => $named->id->asString()]);
        });

        return 'named';
    }

    /**
     * A FIT file's own summary gives the sport (but of what Strava calls virtual) and the numbers. GPX and TCX
     * have none: the sport comes from the line's Strava type (StravaSports), the numbers from the
     * line, as Strava shows them.
     */
    private function add(StravaExportRow $row, ExportFile $file): string
    {
        $recording = $file->recording;
        $startedAt = $recording->startedAt ?? $row->startedAt;
        $sport = StravaSports::of($row->type, $recording->sport);
        $start = $startedAt->setTimezone(new DateTimeZone('UTC'));
        $path = sprintf(
            'activities/%s/%s-%s-strava-%s.%s',
            $start->format('Y'),
            $start->format('Ymd\THis\Z'),
            $sport->asString(),
            preg_replace('/[^0-9A-Za-z]/', '', $row->stravaId),
            $file->format->value,
        );
        $this->files->write($path, $file->contents);
        $activity = new Activity(
            $this->activities->nextId($startedAt),
            ActivitySource::StravaExport,
            null,
            $sport,
            $startedAt,
            $recording->durationSeconds ?? $row->elapsedSeconds ?? 0,
            $recording->distanceMeters ?? $row->distanceMeters ?? 0.0,
            $recording->elevationGainMeters ?? $row->elevationGainMeters,
            $row->name,
            $this->hubLines->withoutLines($row->description),
            null,
            null,
            $path,
        );
        $this->transaction->run(function () use ($activity, $row): void {
            $this->activities->add($activity);
            $this->rememberStravaId($activity, $row);
            $this->events->record('activities.activity.imported', $activity->id, [
                'id' => $activity->id->asString(),
                'path' => $activity->filePath,
            ]);
        });

        return 'added';
    }

    private function rememberStravaId(Activity $activity, StravaExportRow $row): void
    {
        if ($row->stravaId !== '') {
            $this->externalIds->remember($activity->id, ExternalIds::STRAVA, $row->stravaId);
        }
    }
}
