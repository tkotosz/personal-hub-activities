<?php

declare(strict_types=1);

namespace App\Application\SetGarminKey;

use App\Domain\GarminKey;
use App\Domain\InvalidValue;
use DateTimeImmutable;

use function Safe\preg_match;

/** The owner enters the Garmin Personal API key (and when it expires) in the admin app. */
final readonly class SetGarminKey
{
    public function __construct(private GarminKey $key)
    {
    }

    public function run(string $key, ?DateTimeImmutable $expiresAt): ?InvalidValue
    {
        $key = trim($key);
        if ($key === '' || strlen($key) > 4096 || preg_match('/\s/', $key) === 1) {
            return new InvalidValue('key', 'INVALID_KEY', 'Not a Garmin Personal API key.');
        }
        $this->key->set($key, $expiresAt);

        return null;
    }
}
