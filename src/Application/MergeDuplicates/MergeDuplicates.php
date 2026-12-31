<?php

declare(strict_types=1);

namespace App\Application\MergeDuplicates;

use App\Application\MergeDuplicates\Data\MergeReport;
use App\Application\RenewSiteRoutes\RenewSiteRoutes;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityFiles;
use App\Domain\Events;
use App\Domain\ExternalIds;
use App\Domain\SiteActivities;
use App\Domain\TitlePushes;
use App\Domain\Transaction;
use DateTimeImmutable;

/**
 * Merges each activity that came from a Strava export into the Garmin activity it duplicates
 * (one starting within two minutes): the Garmin one takes the export's name and description while
 * it still has Garmin's (Activity::namedByExport()), owed to every title target except Strava,
 * which has that name already, and the duplicate's ids elsewhere (Strava's); the duplicate and its
 * FIT file go. Idempotent: a second run finds
 * nothing to merge.
 *
 * Needed once: an earlier Strava export import matched on Strava's "Activity Date", which can be
 * minutes off the recording's start, and added such activities a second time.
 */
final readonly class MergeDuplicates
{
    public function __construct(
        private Activities $activities,
        private ActivityFiles $files,
        private TitlePushes $pushes,
        private TitleTargets $targets,
        private Events $events,
        private Transaction $transaction,
        private ExternalIds $externalIds,
        private SiteActivities $siteActivities,
        private RenewSiteRoutes $renewSiteRoutes,
    ) {
    }

    public function run(DateTimeImmutable $now): MergeReport
    {
        $merged = $named = 0;
        foreach ($this->activities->fromStravaExport() as $duplicate) {
            $garmin = $this->activities->garminStartedNear($duplicate->startedAt, Activity::SAME_START_SECONDS);
            if ($garmin === null) {
                continue;
            }
            [$renamed, $changed] = $garmin->namedByExport($duplicate->name, $duplicate->description);
            $this->transaction->run(function () use ($duplicate, $garmin, $renamed, $changed, $now): void {
                if ($changed) {
                    $this->activities->update($renamed);
                    $this->targets->oweAllExcept($this->pushes, $renamed, TitleTargets::STRAVA);
                    $this->events->record(
                        'activities.activity.renamed',
                        $renamed->id,
                        ['id' => $renamed->id->asString()],
                    );
                }
                foreach ($this->externalIds->of($duplicate->id) as $target => $externalId) {
                    $this->externalIds->remember($garmin->id, $target, $externalId);
                }
                if ($this->siteActivities->isKeptOff($duplicate->id)) {
                    // the same activity: what the owner kept off their site stays off it
                    $this->siteActivities->keepOff($garmin->id, true);
                }
                $this->activities->remove($duplicate->id);
                $this->events->record('activities.activity.merged', $duplicate->id, [
                    'id' => $duplicate->id->asString(),
                    'into' => $garmin->id->asString(),
                    'path' => $duplicate->filePath,
                ]);
                $this->renewSiteRoutes->run($now);
            });
            if ($duplicate->filePath !== null) {
                $this->files->delete($duplicate->filePath);
            }
            $merged++;
            $named += $changed ? 1 : 0;
        }

        return new MergeReport($merged, $named);
    }
}
