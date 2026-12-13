<?php

declare(strict_types=1);

namespace App\Application\BackfillStravaIds;

use App\Application\BackfillStravaIds\Data\BackfillReport;
use App\Application\ImportStravaExport\ExportLines;
use App\Domain\ExternalIds;
use App\Domain\StravaExports;
use App\Domain\UnreadableFile;

/**
 * Gives the activities the hub has their Strava activity id from the owner's Strava export,
 * matched as the import matches (ExportLines: the file's start first). Changes nothing else:
 * for activities imported before the hub kept these ids. Running it again changes nothing.
 */
final readonly class BackfillStravaIds
{
    public function __construct(
        private StravaExports $exports,
        private ExportLines $lines,
        private ExternalIds $externalIds,
    ) {
    }

    public function run(string $path): BackfillReport
    {
        try {
            $export = $this->exports->open($path);
        } catch (UnreadableFile $e) {
            return new BackfillReport(0, 0, 0, $e->getMessage());
        }
        $remembered = $alreadyKnown = $unmatched = 0;
        try {
            foreach ($export->rows() as $row) {
                $known = $row->stravaId === ''
                    ? null
                    : $this->lines->known($row, $this->lines->activityFile($export, $row));
                if ($known === null) {
                    $unmatched++;
                    continue;
                }
                if (($this->externalIds->of($known->id)[ExternalIds::STRAVA] ?? null) === $row->stravaId) {
                    $alreadyKnown++;
                    continue;
                }
                $this->externalIds->remember($known->id, ExternalIds::STRAVA, $row->stravaId);
                $remembered++;
            }
        } finally {
            $export->close();
        }

        return new BackfillReport($remembered, $alreadyKnown, $unmatched, null);
    }
}
