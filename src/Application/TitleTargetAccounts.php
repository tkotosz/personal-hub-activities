<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\TitleTargetAccount;

/** The owner's accounts at the title targets (through the connections service). */
final readonly class TitleTargetAccounts
{
    /** @param iterable<TitleTargetAccount> $accounts */
    public function __construct(private iterable $accounts)
    {
    }

    /** @return list<TitleTargetAccount> */
    public function all(): array
    {
        $all = [];
        foreach ($this->accounts as $account) {
            $all[] = $account;
        }

        return $all;
    }

    public function find(string $name): ?TitleTargetAccount
    {
        foreach ($this->accounts as $account) {
            if ($account->name() === $name) {
                return $account;
            }
        }

        return null;
    }
}
