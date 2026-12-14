<?php

declare(strict_types=1);

namespace App\Infrastructure;

use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Psr\Log\LoggerInterface;

/**
 * The access tokens of the owner's outside accounts, from personal-hub's connections service
 * (`connections.yaml`; the owner connects and grants them on the admin app's Connections screen).
 * Nothing is kept here: the SDK keeps a token in memory for at most 5 minutes.
 */
final readonly class ConnectionTokens
{
    public function __construct(private Connections $connections, private LoggerInterface $logger)
    {
    }

    /**
     * The provider's access token; null when the owner has not connected or granted it (or its
     * provider refused it: the owner reconnects).
     *
     * @throws ConnectionsUnavailable connections or the provider did not answer: try later
     */
    public function accessToken(string $provider): ?string
    {
        try {
            return $this->connections->credential($provider)->accessToken;
        } catch (NoCredential $missing) {
            $this->logger->info(
                'No {provider} credential: {reason}',
                ['provider' => $provider, 'reason' => $missing->reason],
            );

            return null;
        }
    }

    /** Whether the provider's credential is there now (connections not answering counts as no). */
    public function available(string $provider): bool
    {
        try {
            return $this->accessToken($provider) !== null;
        } catch (ConnectionsUnavailable) {
            return false;
        }
    }

    /** After the provider refused the token (401): ask connections anew next time. */
    public function refused(string $provider): void
    {
        $this->connections->forget($provider);
    }
}
