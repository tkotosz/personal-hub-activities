<?php

declare(strict_types=1);

namespace App\Presentation\Worker;

use App\Application\ImportStravaExport\ImportStravaExport;
use App\Application\Jobs\ImportRequested;
use App\Application\Jobs\PushTitlesRequested;
use App\Application\Jobs\SyncRequested;
use App\Application\PushTitles\PushTitles;
use App\Application\SyncActivities\SyncActivities;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** The worker's way in: jobs from the `jobs` queue and the schedule run the use cases. */
final readonly class Jobs
{
    public function __construct(
        private SyncActivities $sync,
        private PushTitles $push,
        private ImportStravaExport $import,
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
            'leftForLater' => $report->leftForLater,
            'error' => $report->error,
        ]);
    }

    #[AsMessageHandler]
    public function push(PushTitlesRequested $job): void
    {
        $report = $this->push->run($this->clock->now());
        if ($report->pushed + $report->notThereYet + $report->failed > 0) {
            $this->logger->info('Title pushes sent.', (array) $report);
        }
    }

    #[AsMessageHandler]
    public function import(ImportRequested $job): void
    {
        $report = $this->import->run($job->path);
        $this->logger->info('Strava export imported.', ['path' => $job->path] + (array) $report);
    }
}
