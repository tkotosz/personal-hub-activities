<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The owner's connection to a title target (Strava, Ride with GPS): OAuth, once. The owner opens
 * the authorization address in a browser, approves, and the target sends the browser back with a
 * code, which is exchanged here for the tokens (kept encrypted).
 */
interface TitleTargetAccount
{
    /** The same short name as the title target's (`strava`, `ridewithgps`). */
    public function name(): string;

    /** Whether this hub has the target's API client (its id and secret are set). */
    public function configured(): bool;

    public function connected(): bool;

    /** Where the owner approves the connection; null when the target is not configured. */
    public function authorizeUrl(string $redirectUri, string $state): ?string;

    /** Exchanges the code for tokens and keeps them. Gives why it failed, or null. */
    public function connect(string $code, string $redirectUri): ?string;

    /** Revokes the tokens at the target (as far as it answers) and forgets them. */
    public function disconnect(): void;
}
