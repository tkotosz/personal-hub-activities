<?php

declare(strict_types=1);

namespace App\Presentation\Worker;

use App\Application\FindEnds\FindEnds;
use App\Application\FindLinks\FindLinks;
use App\Application\FindSummits\FindSummits;
use App\Application\FindTowns\FindTowns;
use App\Application\FindWeather\FindWeather;
use App\Application\ImportGarminExport\ImportGarminExport;
use App\Application\ImportStravaExport\ImportStravaExport;
use App\Application\Jobs\FindEndsRequested;
use App\Application\Jobs\FindLinksRequested;
use App\Application\Jobs\FindSummitsRequested;
use App\Application\Jobs\FindTownsRequested;
use App\Application\Jobs\FindWeatherRequested;
use App\Application\Jobs\GarminImportRequested;
use App\Application\Jobs\ImportRequested;
use App\Application\Jobs\PushTitlesRequested;
use App\Application\Jobs\RefreshPeaksRequested;
use App\Application\Jobs\RefreshTownsRequested;
use App\Application\Jobs\SyncRequested;
use App\Application\MatchCopies\MatchCopies;
use App\Application\PushTitles\PushTitles;
use App\Application\RefreshCounties\RefreshCounties;
use App\Application\RefreshPeaks\RefreshPeaks;
use App\Application\RefreshTowns\Data\TownsReport;
use App\Application\RefreshTowns\RefreshTowns;
use App\Application\SyncActivities\SyncActivities;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/** The worker's way in: jobs from the `jobs` queue and the schedule run the use cases. */
final readonly class Jobs
{
    /** How long the worker waits before the next batch of a catch-up (and handles events meanwhile). */
    public const int CATCH_UP_PAUSE_MILLISECONDS = 5000;
    /** How long after a sync that added activities their links are looked up: Garmin uploads them
     * to Strava and Ride with GPS with a delay. */
    public const int LINKS_AFTER_SYNC_MILLISECONDS = 600_000;

    /** A batch of weather a minute: the source allows 600 places a minute, and a batch has at most 120. */
    public const int WEATHER_PAUSE_MILLISECONDS = 60_000;

    public function __construct(
        private SyncActivities $sync,
        private PushTitles $push,
        private ImportStravaExport $import,
        private ImportGarminExport $garminImport,
        private FindLinks $findLinks,
        private MatchCopies $matchCopies,
        private RefreshPeaks $refreshPeaks,
        private FindSummits $findSummits,
        private RefreshTowns $refreshTowns,
        private RefreshCounties $refreshCounties,
        private FindTowns $findTowns,
        private FindWeather $findWeather,
        private FindEnds $findEnds,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    #[AsMessageHandler]
    public function sync(SyncRequested $job): void
    {
        $report = $this->sync->run($this->clock->now());
        $this->logger->info('Garmin sync finished.', [
            'added' => $report->added,
            'renamed' => $report->renamed,
            'climbingCorrected' => $report->climbingCorrected,
            'linked' => $report->linked,
            'leftForLater' => $report->leftForLater,
            'error' => $report->error,
        ]);
        if ($report->added > 0) {
            $this->bus->dispatch(new FindSummitsRequested());
            $this->bus->dispatch(new FindTownsRequested());
            $this->bus->dispatch(new FindWeatherRequested());
            $this->bus->dispatch(new FindEndsRequested());
        }
        if ($report->catchUp()) {
            // a history is coming in: the next batch after a short pause, not at the next hourly run
            $this->bus->dispatch(new SyncRequested(), [new DelayStamp(self::CATCH_UP_PAUSE_MILLISECONDS)]);
        } elseif ($report->added > 0) {
            // the new activities' links, once Garmin has had time to upload them elsewhere
            $this->bus->dispatch(new FindLinksRequested(), [new DelayStamp(self::LINKS_AFTER_SYNC_MILLISECONDS)]);
        }
    }

    #[AsMessageHandler]
    public function push(PushTitlesRequested $job): void
    {
        $report = $this->push->run($this->clock->now());
        if ($report->pushed + $report->notThereYet + $report->givenUp + $report->gone + $report->failed > 0) {
            $this->logger->info('Title pushes sent.', (array) $report);
        }
    }

    /** The links: Strava's looked up activity by activity, Ride with GPS's matched from its trip list. */
    #[AsMessageHandler]
    public function findLinks(FindLinksRequested $job): void
    {
        $report = $this->findLinks->run($this->clock->now());
        if ($report->found + $report->notFound + $report->failed > 0) {
            $this->logger->info('Links looked up.', (array) $report);
        }
        $matched = $this->matchCopies->run();
        if ($matched->linked + $matched->failed > 0) {
            $this->logger->info('Copies matched.', (array) $matched);
        }
    }

    #[AsMessageHandler]
    public function refreshPeaks(RefreshPeaksRequested $job): void
    {
        $report = $this->refreshPeaks->run($this->clock->now());
        if ($report->error !== null) {
            $this->logger->warning('Peaks not refreshed: {error}', ['error' => $report->error]);
        }
        if ($report->refreshed !== []) {
            $this->logger->info('Peaks refreshed.', ['countries' => implode(', ', $report->refreshed)]);
            $this->bus->dispatch(new FindSummitsRequested());
        }
        // a country that came through starts the waits from the shortest again
        $next = $report->busy ? ($report->refreshed === [] ? $job : new RefreshPeaksRequested())->next() : null;
        if ($next !== null) {
            $this->bus->dispatch($next, [new DelayStamp($next->waitMilliseconds())]);
        }
    }

    #[AsMessageHandler]
    public function findSummits(FindSummitsRequested $job): void
    {
        $report = $this->findSummits->run($this->clock->now());
        if ($report->checked > 0 || $report->error !== null) {
            $this->logger->info('Summits looked for.', (array) $report);
        }
        if ($report->more) {
            // the history, or a country added: batch by batch, other jobs in between
            $this->bus->dispatch(new FindSummitsRequested(), [new DelayStamp(self::CATCH_UP_PAUSE_MILLISECONDS)]);
        }
    }

    #[AsMessageHandler]
    public function refreshTowns(RefreshTownsRequested $job): void
    {
        $report = $this->refreshTowns->run($this->clock->now());
        if ($report->error !== null) {
            $this->logger->warning('Towns not refreshed: {error}', ['error' => $report->error]);
        }
        if ($report->refreshed !== []) {
            $this->logger->info('Towns refreshed.', ['countries' => implode(', ', $report->refreshed)]);
            $this->bus->dispatch(new FindTownsRequested());
        }
        if ($report->error === null) {
            $report = $this->refreshCounties();
        }
        // a country that came through starts the waits from the shortest again
        $next = $report->busy ? ($report->refreshed === [] ? $job : new RefreshTownsRequested())->next() : null;
        if ($next !== null) {
            $this->bus->dispatch($next, [new DelayStamp($next->waitMilliseconds())]);
        }
    }

    /** After the towns, as the map's server has little time for one asking. */
    private function refreshCounties(): TownsReport
    {
        $report = $this->refreshCounties->run($this->clock->now());
        if ($report->error !== null) {
            $this->logger->warning('Counties not refreshed: {error}', ['error' => $report->error]);
        }
        if ($report->refreshed !== []) {
            $this->logger->info('Counties refreshed.', ['countries' => implode(', ', $report->refreshed)]);
        }

        return $report;
    }

    #[AsMessageHandler]
    public function findTowns(FindTownsRequested $job): void
    {
        $report = $this->findTowns->run($this->clock->now());
        if ($report->checked > 0 || $report->error !== null) {
            $this->logger->info('Towns looked for.', (array) $report);
        }
        if ($report->more) {
            // the history, or a country added: batch by batch, other jobs in between
            $this->bus->dispatch(new FindTownsRequested(), [new DelayStamp(self::CATCH_UP_PAUSE_MILLISECONDS)]);
        }
    }

    #[AsMessageHandler]
    public function findWeather(FindWeatherRequested $job): void
    {
        $report = $this->findWeather->run($this->clock->now());
        if ($report->error !== null) {
            $this->logger->warning('Weather not looked up: {error}', ['error' => $report->error]);
        }
        if ($report->found + $report->without > 0) {
            $this->logger->info('Weather looked up.', (array) $report);
        }
        if ($report->more) {
            // the history: batch by batch
            $this->bus->dispatch(new FindWeatherRequested(), [new DelayStamp(self::WEATHER_PAUSE_MILLISECONDS)]);
        }
    }

    #[AsMessageHandler]
    public function findEnds(FindEndsRequested $job): void
    {
        $report = $this->findEnds->run();
        if ($report->error !== null) {
            $this->logger->warning('Starts, ends and routes not read: {error}', ['error' => $report->error]);
        }
        if ($report->found + $report->without > 0) {
            $this->logger->info('Starts, ends and routes read.', (array) $report);
        }
        if ($report->more) {
            // the history: batch by batch, other jobs in between
            $this->bus->dispatch(new FindEndsRequested(), [new DelayStamp(self::CATCH_UP_PAUSE_MILLISECONDS)]);
        }
    }

    #[AsMessageHandler]
    public function import(ImportRequested $job): void
    {
        $report = $this->import->run($job->path);
        $this->logger->info('Strava export imported.', ['path' => $job->path] + (array) $report);
    }

    #[AsMessageHandler]
    public function importGarmin(GarminImportRequested $job): void
    {
        $report = $this->garminImport->run($job->path);
        $this->logger->info('Garmin export imported.', ['path' => $job->path] + (array) $report);
    }
}
