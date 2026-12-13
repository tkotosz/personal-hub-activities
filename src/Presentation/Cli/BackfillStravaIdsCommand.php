<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\BackfillStravaIds\BackfillStravaIds;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    'activities:backfill-strava-ids',
    'Gives the activities their Strava ids from a Strava export in the hub\'s files (nothing else changes).',
)]
final readonly class BackfillStravaIdsCommand
{
    public function __construct(private BackfillStravaIds $backfill)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('The export ZIP\'s path in the hub\'s files.')] string $path,
    ): int {
        $report = $this->backfill->run($path);
        if ($report->error !== null) {
            $output->writeln('<error>' . $report->error . '</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf(
            'Remembered %d, already known %d, unmatched %d.',
            $report->remembered,
            $report->alreadyKnown,
            $report->unmatched,
        ));

        return Command::SUCCESS;
    }
}
