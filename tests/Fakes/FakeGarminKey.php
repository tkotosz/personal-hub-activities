<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\GarminKey;
use DateTimeImmutable;

/** The Garmin key as a test sets it (the real one comes from the connections service). */
final class FakeGarminKey implements GarminKey
{
    public ?string $key = null;

    public ?DateTimeImmutable $expiresAt = null;

    public function current(): ?string
    {
        return $this->key;
    }

    public function expiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }
}
