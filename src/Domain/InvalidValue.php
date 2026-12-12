<?php

declare(strict_types=1);

namespace App\Domain;

/** A value that could not be read: which field, and why (a domain error, not an exception). */
final readonly class InvalidValue
{
    public function __construct(
        public string $field,
        public string $code,
        public string $message,
    ) {
    }
}
