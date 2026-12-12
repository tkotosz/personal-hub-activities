<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\SetGarminKey\SetGarminKey;
use DateTimeImmutable;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function Safe\stream_get_contents;

/** The key is read from standard input, so it never shows in the process list or a history. */
#[AsCommand('activities:set-garmin-key', 'Keeps the Garmin Personal API key read from standard input.')]
final readonly class SetGarminKeyCommand
{
    public function __construct(private SetGarminKey $setKey)
    {
    }

    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        #[Option('When the key expires (ISO 8601 date).')] ?string $expiresAt = null,
    ): int {
        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $key = stream_get_contents($stream ?? STDIN);
        try {
            $expires = $expiresAt === null ? null : new DateTimeImmutable($expiresAt);
        } catch (Exception) {
            $output->writeln('<error>--expires-at is not a date.</error>');

            return Command::INVALID;
        }
        $error = $this->setKey->run($key, $expires);
        if ($error !== null) {
            $output->writeln('<error>' . $error->message . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('The Garmin key is kept.');

        return Command::SUCCESS;
    }
}
