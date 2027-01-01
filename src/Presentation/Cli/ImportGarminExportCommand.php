<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\ImportGarminExport\ImportGarminExport;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    'activities:import-garmin-export',
    'Adds the activities the hub lacks from a Garmin account export in the hub\'s files.',
)]
final readonly class ImportGarminExportCommand
{
    public function __construct(private ImportGarminExport $import, private ClockInterface $clock)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('The export ZIP\'s path in the hub\'s files.')] string $path,
    ): int {
        $report = $this->import->run($path, $this->clock->now());
        if ($report->error !== null) {
            $output->writeln('<error>' . $report->error . '</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf(
            'Added %d (%d without a file), linked %d, already there %d.',
            $report->added + $report->withoutFile,
            $report->withoutFile,
            $report->linked,
            $report->known,
        ));

        return Command::SUCCESS;
    }
}
