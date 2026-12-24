<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;
use Throwable;

final class TownsUnavailable extends RuntimeException
{
    /** @param bool $busy the map had no time for the question: worth asking again soon */
    public function __construct(string $message, ?Throwable $previous = null, public readonly bool $busy = false)
    {
        parent::__construct($message, 0, $previous);
    }
}
