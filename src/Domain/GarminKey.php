<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The owner's Garmin Personal API key, kept encrypted; entered in the admin app. */
interface GarminKey
{
    public function current(): ?string;

    public function set(string $key, ?DateTimeImmutable $expiresAt): void;

    /** When the key stops working (as the owner entered it), for the reminder. */
    public function expiresAt(): ?DateTimeImmutable;
}
