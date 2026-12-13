<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\ForgetExportPushes\ForgetExportPushes;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    'activities:forget-export-pushes',
    'Drops the Strava pushes owed for names that came from that Strava export (once; safe to repeat).',
)]
final readonly class ForgetExportPushesCommand
{
    public function __construct(private ForgetExportPushes $forget)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('The export ZIP\'s path in the hub\'s files.')] string $path,
    ): int {
        $report = $this->forget->run($path);
        if ($report->error !== null) {
            $output->writeln('<error>' . $report->error . '</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Strava pushes dropped: %d.', $report->forgotten));

        return Command::SUCCESS;
    }
}
