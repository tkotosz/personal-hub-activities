<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\MergeDuplicates\MergeDuplicates;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    'activities:merge-duplicates',
    'Merges activities from a Strava export into the Garmin activities they duplicate (once; safe to repeat).',
)]
final readonly class MergeDuplicatesCommand
{
    public function __construct(private MergeDuplicates $merge, private ClockInterface $clock)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $report = $this->merge->run($this->clock->now());
        $output->writeln(sprintf('Merged %d, of them named from the export %d.', $report->merged, $report->named));

        return Command::SUCCESS;
    }
}
