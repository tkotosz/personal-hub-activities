<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Transaction;

/** For the in-memory adapters: nothing to roll back. */
final class ImmediateTransaction implements Transaction
{
    public function run(callable $change): mixed
    {
        return $change();
    }
}
