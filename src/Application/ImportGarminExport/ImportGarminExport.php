<?php

declare(strict_types=1);

namespace App\Application\ImportGarminExport;

use App\Application\ImportGarminExport\Data\GarminImportReport;
use App\Application\RenewSiteRoutes\RenewSiteRoutes;
use App\Application\SyncActivities\SyncActivities;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityFileReader;
use App\Domain\ActivityFiles;
use App\Domain\ActivitySource;
use App\Domain\Description;
use App\Domain\Events;
use App\Domain\GarminActivity;
use App\Domain\GarminExports;
use App\Domain\Transaction;
use App\Domain\UnreadableFile;
use DateTimeImmutable;

/**
 * Brings the owner's Garmin history in from their Garmin account export (their own data, a ZIP
 * they uploaded to the hub's files), instead of downloading it activity by activity from
 * Garmin's API. Afterwards the sync finds every activity it lists already there (by its Garmin
 * id), so nothing comes in twice.
 *
 * An activity the hub has from Garmin is left alone. One the hub has from elsewhere (a Strava
 * export), at the same start time, is linked to its Garmin id. Every other one is added with its
 * FIT file, which the export holds among many other files: the file is found by its start time.
 * The names are Garmin's at the time of the export; a newer rename in Garmin Connect comes with
 * the next sync, as usual. Nothing is owed to Strava or Ride with GPS: the export is history.
 */
final readonly class ImportGarminExport
{
    public function __construct(
        private GarminExports $exports,
        private Activities $activities,
        private ActivityFiles $files,
        private ActivityFileReader $reader,
        private Events $events,
        private Transaction $transaction,
        private RenewSiteRoutes $renewSiteRoutes,
    ) {
    }

    public function run(string $path, DateTimeImmutable $now): GarminImportReport
    {
        try {
            $export = $this->exports->open($path);
        } catch (UnreadableFile $e) {
            return new GarminImportReport(0, 0, 0, 0, $e->getMessage());
        }
        $added = $linked = $known = 0;
        try {
            /** @var list<GarminActivity> $missing the listed activities the hub does not have */
            $missing = [];
            foreach ($export->activities() as $listed) {
                if ($this->activities->byGarminId($listed->id) !== null) {
                    $known++;
                    continue;
                }
                $near = $this->activities->startedNear($listed->startedAt, Activity::SAME_START_SECONDS);
                if ($near !== null && $near->garminId === null) {
                    $this->link($near, $listed, $now);
                    $linked++;
                    continue;
                }
                $missing[] = $listed;
            }
            foreach ($export->fitFiles() as $contents) {
                if ($missing === []) {
                    break;
                }
                try {
                    $start = $this->reader->startOf($contents);
                } catch (UnreadableFile) {
                    continue;
                }
                $index = $start === null ? null : self::closest($missing, $start);
                if ($index !== null) {
                    $this->add($missing[$index], $this->reader->plain($contents));
                    $added++;
                    array_splice($missing, $index, 1);
                }
            }
            foreach ($missing as $listed) {
                $this->add($listed, null);
            }
        } finally {
            $export->close();
        }

        return new GarminImportReport($added, $linked, $known, count($missing), null);
    }

    private function link(Activity $near, GarminActivity $listed, DateTimeImmutable $now): void
    {
        $linked = $near->linkedToGarmin($listed->id, $listed->sport, $listed->name, $listed->description);
        $this->transaction->run(function () use ($near, $linked, $now): void {
            $this->activities->update($linked);
            if (!$linked->sport->equals($near->sport)) {
                // it was virtual: its route leaves the owner's site
                $this->renewSiteRoutes->run($now);
            }
        });
    }

    private function add(GarminActivity $listed, ?string $contents): void
    {
        $path = null;
        if ($contents !== null) {
            $path = SyncActivities::pathOf($listed);
            $this->files->write($path, $contents);
        }
        $activity = new Activity(
            $this->activities->nextId($listed->startedAt),
            ActivitySource::Garmin,
            $listed->id,
            $listed->sport,
            $listed->startedAt,
            $listed->durationSeconds,
            $listed->distanceMeters,
            $listed->elevationGainMeters,
            $listed->name,
            $listed->description ?? Description::empty(),
            $listed->name->asString(),
            $listed->description?->asString(),
            $path,
        );
        $this->transaction->run(function () use ($activity): void {
            $this->activities->add($activity);
            $this->events->record('activities.activity.imported', $activity->id, [
                'id' => $activity->id->asString(),
                'path' => $activity->filePath,
            ]);
        });
    }

    /**
     * The listed activity that started closest to a file's start, within the same-start window.
     *
     * @param list<GarminActivity> $missing
     */
    private static function closest(array $missing, DateTimeImmutable $start): ?int
    {
        $best = null;
        $bestDistance = Activity::SAME_START_SECONDS + 1;
        foreach ($missing as $index => $listed) {
            $distance = abs($listed->startedAt->getTimestamp() - $start->getTimestamp());
            if ($distance < $bestDistance) {
                $best = $index;
                $bestDistance = $distance;
            }
        }

        return $best;
    }
}
