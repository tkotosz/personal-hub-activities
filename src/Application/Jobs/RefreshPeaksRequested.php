<?php

declare(strict_types=1);

namespace App\Application\Jobs;

/**
 * Read the peaks of the countries that are due from the map again. A busy map asks for a short wait
 * that doubles with every further try: after RETRIES of them the next hourly run goes on.
 */
final readonly class RefreshPeaksRequested
{
    private const int RETRIES = 5;
    private const int FIRST_WAIT_MILLISECONDS = 15_000;

    public function __construct(
        /** How many tries in a row found the map busy before this one. */
        public int $retry = 0,
    ) {
    }

    /** The try after this one found the map busy; null: enough for now. */
    public function next(): ?self
    {
        return $this->retry < self::RETRIES ? new self($this->retry + 1) : null;
    }

    /** How long this try waits. */
    public function waitMilliseconds(): int
    {
        return $this->retry === 0 ? 0 : self::FIRST_WAIT_MILLISECONDS * 2 ** ($this->retry - 1);
    }
}
