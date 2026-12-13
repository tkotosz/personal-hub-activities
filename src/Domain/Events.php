<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Announces a change on the platform's `events` exchange (CloudEvents, type
 * `activities.activity.<pastTenseAction>`), in the same transaction as the change.
 */
interface Events
{
    /** @param array<string, scalar|null> $data thin: ids and key fields only */
    public function record(string $type, ActivityId $subject, array $data): void;

    /**
     * An event about something other than one activity (a reindex answered: its id as the subject).
     *
     * @param array<string, scalar|null> $data
     */
    public function recordAbout(string $type, string $subject, array $data): void;
}
