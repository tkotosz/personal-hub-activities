<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\ImportStravaExport\ImportStravaExport;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    'activities:import-strava-export',
    'Takes names (and missing activities) from a Strava export in the hub\'s files.',
)]
final readonly class ImportStravaExportCommand
{
    public function __construct(private ImportStravaExport $import)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('The export ZIP\'s path in the hub\'s files.')] string $path,
    ): int {
        $report = $this->import->run($path);
        if ($report->error !== null) {
            $output->writeln('<error>' . $report->error . '</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Named %d, added %d, skipped %d.', $report->named, $report->added, $report->skipped));

        return Command::SUCCESS;
    }
}
