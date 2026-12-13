<?php

declare(strict_types=1);

namespace App\Infrastructure;

/**
 * Keeps a minimum gap between the requests to one API, so a long queue of pushes (hundreds of
 * names after an import) reaches it at a steady pace instead of in a burst.
 */
final class RequestPacer
{
    private float $last = 0.0;

    public function __construct(private readonly int $gapMilliseconds)
    {
    }

    public function wait(): void
    {
        if ($this->gapMilliseconds <= 0) {
            return;
        }
        $due = $this->last + $this->gapMilliseconds / 1000;
        $now = microtime(true);
        if ($now < $due) {
            usleep((int) (($due - $now) * 1_000_000));
        }
        $this->last = microtime(true);
    }
}
