<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\GarminKey;
use DateTimeImmutable;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use RuntimeException;

/**
 * The Garmin Personal API key from personal-hub's connections service: a `fields` provider
 * (`garmin`, its field `key`, with the expiry the owner enters), granted to activities on the
 * Connections screen. connections reminds the owner before it expires.
 */
final readonly class ConnectionsGarminKey implements GarminKey
{
    public function __construct(private Connections $connections)
    {
    }

    public function current(): ?string
    {
        try {
            $key = $this->connections->credential('garmin')->fields['key'] ?? null;
        } catch (NoCredential) {
            return null;
        } catch (ConnectionsUnavailable $e) {
            throw new RuntimeException('connections did not answer for the Garmin key: ' . $e->getMessage(), 0, $e);
        }

        return $key === '' ? null : $key;
    }

    public function expiresAt(): ?DateTimeImmutable
    {
        try {
            return $this->connections->credential('garmin')->expiresAt;
        } catch (NoCredential | ConnectionsUnavailable) {
            return null;
        }
    }
}
