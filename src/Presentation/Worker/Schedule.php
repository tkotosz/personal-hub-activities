<?php

declare(strict_types=1);

namespace App\Presentation\Worker;

use App\Application\Jobs\FindLinksRequested;
use App\Application\Jobs\PushTitlesRequested;
use App\Application\Jobs\SyncRequested;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/** Every hour a Garmin sync and the links; every 15 minutes the title pushes (run by the worker). */
#[AsSchedule('activities')]
final readonly class Schedule implements ScheduleProviderInterface
{
    public function getSchedule(): SymfonySchedule
    {
        return new SymfonySchedule()
            ->add(RecurringMessage::every('1 hour', new SyncRequested()))
            ->add(RecurringMessage::every('15 minutes', new PushTitlesRequested()))
            ->add(RecurringMessage::every('1 hour', new FindLinksRequested()));
    }
}
