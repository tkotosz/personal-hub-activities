<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Application\ConnectTitleTarget\ConnectTitleTarget;
use App\Application\TitleTargetAccounts;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function Safe\parse_url;

/**
 * Connects Strava once, from a terminal (on the server: `docker compose exec activities
 * bin/console activities:connect-strava`). Strava always accepts `localhost` as the address to
 * send the browser back to, so the Strava app's callback domain stays as it is: the owner opens
 * the printed address, approves, and pastes the address the browser ends on (a page that does
 * not load, `http://localhost/strava-callback?...code=...`).
 */
#[AsCommand(
    'activities:connect-strava',
    'Connects Strava (for renames): open the address, approve, paste the address you end on.',
)]
final readonly class ConnectStravaCommand
{
    public const string REDIRECT = 'http://localhost/strava-callback';

    public function __construct(private TitleTargetAccounts $accounts, private ConnectTitleTarget $connect)
    {
    }

    public function __invoke(InputInterface $input, OutputInterface $output): int
    {
        $state = bin2hex(random_bytes(16));
        $url = $this->accounts->find('strava')?->authorizeUrl(self::REDIRECT, $state);
        if ($url === null) {
            $output->writeln('<error>Strava is not configured: set STRAVA_CLIENT_ID and STRAVA_CLIENT_SECRET.</error>');

            return Command::FAILURE;
        }
        $output->writeln('1. Open this address in a browser logged in to Strava, and approve:');
        $output->writeln('');
        $output->writeln('   ' . $url);
        $output->writeln('');
        $output->writeln('2. Strava sends the browser to a localhost address that does not load.');
        $output->writeln('   Copy that whole address from the address bar and paste it here:');
        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $line = fgets($stream ?? STDIN); // false at the end of input: nothing pasted
        $pasted = trim($line === false ? '' : $line);
        $query = parse_url($pasted, PHP_URL_QUERY);
        parse_str(is_string($query) ? $query : '', $params);
        $code = is_string($params['code'] ?? null) ? $params['code'] : '';
        $scope = is_string($params['scope'] ?? null) ? $params['scope'] : '';
        if (($params['state'] ?? null) !== $state) {
            $output->writeln('<error>That address is not the answer to this request: start again.</error>');

            return Command::FAILURE;
        }
        if (!str_contains($scope, 'activity:write') || !str_contains($scope, 'activity:read_all')) {
            $output->writeln(
                '<error>Strava did not grant renaming and reading all activities: start again.</error>',
            );

            return Command::FAILURE;
        }
        $error = $this->connect->run('strava', $code, self::REDIRECT);
        if ($error !== null) {
            $output->writeln('<error>' . $error->message . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('Strava is connected: renames go there from the next push.');

        return Command::SUCCESS;
    }
}
