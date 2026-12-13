<?php

declare(strict_types=1);

namespace App\Application\ForgetExportPushes;

use App\Application\ForgetExportPushes\Data\ForgetReport;
use App\Application\ImportStravaExport\ExportLines;
use App\Application\TitleTargets;
use App\Domain\StravaExports;
use App\Domain\TitlePushes;
use App\Domain\UnreadableFile;

/**
 * Drops the Strava pushes owed for names that came from Strava's own export: Strava has them
 * already. A push stays when the activity's name is no longer the export's (renamed since).
 * Idempotent. Needed once: an earlier import owed every target, Strava included.
 */
final readonly class ForgetExportPushes
{
    public function __construct(
        private StravaExports $exports,
        private ExportLines $lines,
        private TitlePushes $pushes,
    ) {
    }

    public function run(string $path): ForgetReport
    {
        try {
            $export = $this->exports->open($path);
        } catch (UnreadableFile $e) {
            return new ForgetReport(0, $e->getMessage());
        }
        $forgotten = 0;
        try {
            foreach ($export->rows() as $row) {
                $known = $this->lines->known($row, $this->lines->activityFile($export, $row));
                if ($known === null || $known->name->asString() !== $row->name->asString()) {
                    continue;
                }
                foreach ($this->pushes->pendingFor($known->id) as $pending) {
                    if ($pending->target === TitleTargets::STRAVA) {
                        $this->pushes->done($known->id, TitleTargets::STRAVA);
                        $forgotten++;
                    }
                }
            }
        } finally {
            $export->close();
        }

        return new ForgetReport($forgotten, null);
    }
}
