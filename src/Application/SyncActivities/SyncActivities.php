<?php

declare(strict_types=1);

namespace App\Application\SyncActivities;

use App\Application\SyncActivities\Data\SyncReport;
use App\Application\TitleTargets;
use App\Application\TurnedOutVirtual;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityFiles;
use App\Domain\ActivitySource;
use App\Domain\Description;
use App\Domain\Events;
use App\Domain\Garmin;
use App\Domain\GarminActivity;
use App\Domain\GarminUnavailable;
use App\Domain\SyncStatus;
use App\Domain\TitlePushes;
use App\Domain\Transaction;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Brings Garmin's activities into the hub: every new one is kept with its original file (in the
 * shared `activities/` folder of files), and a name or description changed in Garmin Connect
 * becomes the hub's (and is pushed to the title targets).
 *
 * Garmin lists newest first. Every run reads the whole list (a few calls) and downloads at most
 * `$downloadLimit` new files; when more are left, the worker runs it again shortly after
 * (SyncReport::catchUp()), so a history comes in within minutes, in batches. Names are read
 * again for the last `RENAME_WINDOW_DAYS` days only: older ones are not renamed in Garmin any more.
 * The climbing is compared for all of them: a wrong one is often corrected long after. So is whether it was
 * virtual: then its summits, towns and weather go, and its route on the owner's site, in the same transaction.
 *
 * An activity the hub has from elsewhere (a Strava export), at the same start, is linked to its
 * Garmin id instead of coming in twice.
 */
final readonly class SyncActivities
{
    public const int RENAME_WINDOW_DAYS = 14;
    /** A new activity this recent gets its Garmin name pushed too (older ones are history). */
    public const int PUSH_NEW_WITHIN_HOURS = 48;

    public function __construct(
        private Garmin $garmin,
        private Activities $activities,
        private ActivityFiles $files,
        private TitlePushes $pushes,
        private TitleTargets $targets,
        private Events $events,
        private Transaction $transaction,
        private SyncStatus $status,
        private TurnedOutVirtual $turnedOutVirtual,
        private int $downloadLimit,
    ) {
    }

    public function run(DateTimeImmutable $now): SyncReport
    {
        $added = $renamed = $climbingCorrected = $linked = $leftForLater = 0;
        $renameFrom = $now->sub(new DateInterval('P' . self::RENAME_WINDOW_DAYS . 'D'));
        try {
            foreach ($this->garmin->activities() as $listed) {
                $known = $this->activities->byGarminId($listed->id);
                if ($known !== null) {
                    $corrected = $known->climbedOnGarmin($listed->elevationGainMeters);
                    if ($corrected !== $known) {
                        $this->transaction->run(fn () => $this->activities->update($corrected));
                        $known = $corrected;
                        $climbingCorrected++;
                    }
                    $known = $this->takeSport($known, $listed, $now);
                    if ($listed->startedAt >= $renameFrom && $this->takeNames($known, $listed)) {
                        $renamed++;
                    }
                    continue;
                }
                $near = $this->activities->startedNear($listed->startedAt, Activity::SAME_START_SECONDS);
                if ($near !== null && $near->garminId === null) {
                    // the hub has it from elsewhere (a Strava export): the same activity, not a new one
                    $this->link($near, $listed, $now);
                    $linked++;
                    continue;
                }
                if ($added >= $this->downloadLimit) {
                    $leftForLater++;
                    continue;
                }
                $this->add($listed, $now);
                $added++;
            }
        } catch (GarminUnavailable $e) {
            $this->status->record($now, $added, $renamed, $e->getMessage());

            return new SyncReport($added, $renamed, $climbingCorrected, $linked, $leftForLater, $e->getMessage());
        }
        $this->status->record($now, $added, $renamed, null);

        return new SyncReport($added, $renamed, $climbingCorrected, $linked, $leftForLater, null);
    }

    private function takeSport(Activity $known, GarminActivity $listed, DateTimeImmutable $now): Activity
    {
        $seen = $known->sportOnGarmin($listed->sport);
        if ($seen !== $known) {
            $this->transaction->run(function () use ($seen, $now): void {
                $this->activities->update($seen);
                $this->turnedOutVirtual->run($seen, $now);
            });
        }

        return $seen;
    }

    private function link(Activity $near, GarminActivity $listed, DateTimeImmutable $now): void
    {
        $linked = $near->linkedToGarmin($listed->id, $listed->sport, $listed->name, $listed->description);
        $this->transaction->run(function () use ($near, $linked, $now): void {
            $this->activities->update($linked);
            if (!$linked->sport->equals($near->sport)) {
                $this->turnedOutVirtual->run($linked, $now);
            }
        });
    }

    private function takeNames(Activity $known, GarminActivity $listed): bool
    {
        [$seen, $changed] = $known->seenOnGarmin($listed->name, $listed->description);
        $garminUnchanged = $seen->garminName === $known->garminName
            && $seen->garminDescription === $known->garminDescription;
        if (!$changed && $garminUnchanged) {
            return false;
        }
        $this->transaction->run(function () use ($seen, $changed): void {
            $this->activities->update($seen);
            if ($changed) {
                $this->targets->oweAll($this->pushes, $seen);
                $this->events->record('activities.activity.renamed', $seen->id, ['id' => $seen->id->asString()]);
            }
        });

        return $changed;
    }

    private function add(GarminActivity $listed, DateTimeImmutable $now): void
    {
        $path = null;
        if (!$listed->manual) {
            $path = self::pathOf($listed);
            $this->files->write($path, $this->garmin->originalFile($listed->id));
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
        $recent = $listed->startedAt >= $now->sub(new DateInterval('PT' . self::PUSH_NEW_WITHIN_HOURS . 'H'));
        $this->transaction->run(function () use ($activity, $recent): void {
            $this->activities->add($activity);
            if ($recent) {
                $this->targets->oweAll($this->pushes, $activity);
            }
            $this->events->record('activities.activity.imported', $activity->id, [
                'id' => $activity->id->asString(),
                'path' => $activity->filePath,
            ]);
        });
    }

    /** `activities/<year>/<start, UTC>-<sport>-garmin-<id>.fit`: sorts by time in any file list. */
    public static function pathOf(GarminActivity $listed): string
    {
        $start = $listed->startedAt->setTimezone(new DateTimeZone('UTC'));

        return sprintf(
            'activities/%s/%s-%s-garmin-%s.fit',
            $start->format('Y'),
            $start->format('Ymd\THis\Z'),
            $listed->sport->asString(),
            $listed->id->asString(),
        );
    }
}
