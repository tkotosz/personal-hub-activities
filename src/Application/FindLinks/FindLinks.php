<?php

declare(strict_types=1);

namespace App\Application\FindLinks;

use App\Application\FindLinks\Data\LinksReport;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\ExternalIds;
use App\Domain\LinkLookups;
use App\Domain\LocateOutcome;
use DateInterval;
use DateTimeImmutable;

/**
 * Finds the copies on the searched title targets (Strava) of activities whose id there the hub does
 * not know, by start time, without renaming anything: for the links (Activity.links). Activities
 * with a name owed to a target are left to the push, which finds the copy anyway. The listed
 * targets (Ride with GPS) are linked by MatchCopies instead.
 *
 * A few a run, newest first (each lookup is a request or more: Strava's read limit is 100 requests
 * in 15 minutes and 1,000 a day). A lookup that found nothing is tried again after an hour for an
 * activity from the last three days (Garmin uploads to Strava and Ride with GPS with a delay), and
 * after a week for an older one. An activity more than ten days old (the three days and that week)
 * not found is not on that target and never will be (only on Garmin, never uploaded there): it is
 * not looked up there again, and neither is an activity the target does not take. A target that is
 * not connected is skipped; one that fails stops for the run.
 */
final readonly class FindLinks
{
    public const int BATCH = 20;
    private const int RECENT_DAYS = 3;
    private const int GIVE_UP_DAYS = self::RECENT_DAYS + 7;

    public function __construct(
        private LinkLookups $lookups,
        private Activities $activities,
        private TitleTargets $targets,
        private ExternalIds $externalIds,
    ) {
    }

    public function run(DateTimeImmutable $now, int $limit = self::BATCH): LinksReport
    {
        $found = $notFound = $failed = 0;
        foreach ($this->targets->searched() as $target) {
            foreach ($this->lookups->due($target->name(), $now, $limit) as $id) {
                $activity = $this->activities->get($id);
                if ($activity === null) {
                    continue;
                }
                if (!$target->takes($activity)) {
                    $this->lookups->notThere($id, $target->name());
                    continue;
                }
                $result = $target->locate($activity);
                if ($result->outcome === LocateOutcome::Found && $result->externalId !== null) {
                    $this->externalIds->remember($id, $target->name(), $result->externalId);
                    $found++;
                    continue;
                }
                if ($result->outcome === LocateOutcome::NotFound) {
                    if ($activity->startedAt < $now->sub(new DateInterval('P' . self::GIVE_UP_DAYS . 'D'))) {
                        $this->lookups->notThere($id, $target->name());
                        $notFound++;
                        continue;
                    }
                    $recent = $activity->startedAt > $now->sub(new DateInterval('P' . self::RECENT_DAYS . 'D'));
                    $retryAt = $now->add(new DateInterval($recent ? 'PT1H' : 'P7D'));
                    $this->lookups->notFound($id, $target->name(), $retryAt);
                    $notFound++;
                    continue;
                }
                // Not connected: nothing to look up there. Failed: try again on the next run.
                $failed += $result->outcome === LocateOutcome::Failed ? 1 : 0;
                break;
            }
        }

        return new LinksReport($found, $notFound, $failed);
    }
}
