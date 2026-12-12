<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The last sync's result, for the admin app and the alert. */
interface SyncStatus
{
    public function record(DateTimeImmutable $at, int $added, int $updated, ?string $error): void;

    /** @return ?array{at: DateTimeImmutable, added: int, updated: int, error: ?string} */
    public function last(): ?array;
}
