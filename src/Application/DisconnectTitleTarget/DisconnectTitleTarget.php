<?php

declare(strict_types=1);

namespace App\Application\DisconnectTitleTarget;

use App\Application\TitleTargetAccounts;
use App\Domain\InvalidValue;

/** The owner disconnects Strava or Ride with GPS: the tokens are revoked there and forgotten. */
final readonly class DisconnectTitleTarget
{
    public function __construct(private TitleTargetAccounts $accounts)
    {
    }

    public function run(string $target): ?InvalidValue
    {
        $account = $this->accounts->find($target);
        if ($account === null) {
            return new InvalidValue('target', 'UNKNOWN_TARGET', 'No such title target: strava or ridewithgps.');
        }
        $account->disconnect();

        return null;
    }
}
