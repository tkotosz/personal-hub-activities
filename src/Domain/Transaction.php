<?php

declare(strict_types=1);

namespace App\Domain;

/** Runs a change and its events as one: all of it is kept, or none. */
interface Transaction
{
    /**
     * @template T
     * @param callable(): T $change
     * @return T
     */
    public function run(callable $change): mixed;
}
