<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The owner's Garmin Personal API key, entered on the admin app's Connections screen. */
interface GarminKey
{
    /**
     * The key; null when the owner has not entered or granted it.
     *
     * @throws RuntimeException the key could not be read now
     */
    public function current(): ?string;

    /** When the key stops working (as the owner entered it); null when unknown. */
    public function expiresAt(): ?DateTimeImmutable;
}
