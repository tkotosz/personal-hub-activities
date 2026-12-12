<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\SyncActivities\SyncActivities;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('activities:sync', 'Brings new activities and renames from Garmin into the hub now.')]
final readonly class SyncCommand
{
    public function __construct(
        private SyncActivities $sync,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $report = $this->sync->run($this->clock->now());
        $output->writeln(sprintf(
            'Added %d, renamed %d, left for the next run %d.',
            $report->added,
            $report->renamed,
            $report->leftForLater,
        ));
        if ($report->error !== null) {
            $output->writeln('<error>' . $report->error . '</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
