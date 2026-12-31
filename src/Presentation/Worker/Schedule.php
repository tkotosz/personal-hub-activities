<?php

declare(strict_types=1);

namespace App\Presentation\Worker;

use App\Application\Jobs\FindEndsRequested;
use App\Application\Jobs\FindLinksRequested;
use App\Application\Jobs\FindSummitsRequested;
use App\Application\Jobs\FindTownsRequested;
use App\Application\Jobs\FindWeatherRequested;
use App\Application\Jobs\PushTitlesRequested;
use App\Application\Jobs\RefreshPeaksRequested;
use App\Application\Jobs\RefreshTownsRequested;
use App\Application\Jobs\RenewSiteRoutesRequested;
use App\Application\Jobs\SyncRequested;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Every hour a Garmin sync, the links, the peaks and the towns that are due, the summits, the towns
 * gone through, the weather and the starts, ends and routes; every 15 minutes the title pushes
 * that a rename did not send at once: new activities, new lines and what is tried again; every night the
 * routes on the owner's site (run by the worker).
 */
#[AsSchedule('activities')]
final readonly class Schedule implements ScheduleProviderInterface
{
    /** A day of its own, so that the hour is the same whenever the worker started (UTC). */
    private const string NIGHTLY_FROM = '2026-01-01T02:30:00Z';

    public function getSchedule(): SymfonySchedule
    {
        return new SymfonySchedule()
            ->add(RecurringMessage::every('1 hour', new SyncRequested()))
            ->add(RecurringMessage::every('15 minutes', new PushTitlesRequested()))
            ->add(RecurringMessage::every('1 hour', new FindLinksRequested()))
            ->add(RecurringMessage::every('1 hour', new RefreshPeaksRequested()))
            ->add(RecurringMessage::every('1 hour', new FindSummitsRequested()))
            ->add(RecurringMessage::every('1 hour', new RefreshTownsRequested()))
            ->add(RecurringMessage::every('1 hour', new FindTownsRequested()))
            ->add(RecurringMessage::every('1 hour', new FindWeatherRequested()))
            ->add(RecurringMessage::every('1 hour', new FindEndsRequested()))
            ->add(RecurringMessage::every('1 day', new RenewSiteRoutesRequested(), self::NIGHTLY_FROM));
    }
}
