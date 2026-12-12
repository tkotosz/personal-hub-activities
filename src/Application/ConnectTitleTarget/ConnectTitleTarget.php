<?php

declare(strict_types=1);

namespace App\Application\ConnectTitleTarget;

use App\Application\TitleTargetAccounts;
use App\Domain\InvalidValue;

/**
 * The owner approved the connection at Strava or Ride with GPS, and the target sent back a code:
 * it is exchanged for the tokens. Changes owed to the target while it was not connected go out
 * with the next push.
 */
final readonly class ConnectTitleTarget
{
    public function __construct(private TitleTargetAccounts $accounts)
    {
    }

    public function run(string $target, string $code, string $redirectUri): ?InvalidValue
    {
        $account = $this->accounts->find($target);
        if ($account === null) {
            return new InvalidValue('target', 'UNKNOWN_TARGET', 'No such title target: strava or ridewithgps.');
        }
        if (!$account->configured()) {
            return new InvalidValue('target', 'NOT_CONFIGURED', 'This hub has no API client for ' . $target . '.');
        }
        if (trim($code) === '') {
            return new InvalidValue('code', 'REQUIRED', 'The code from the target is missing.');
        }
        $failure = $account->connect(trim($code), $redirectUri);

        return $failure === null ? null : new InvalidValue('code', 'CONNECT_FAILED', $failure);
    }
}
