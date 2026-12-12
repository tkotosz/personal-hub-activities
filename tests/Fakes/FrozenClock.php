<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class FrozenClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-12T12:00:00Z');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function setTo(DateTimeImmutable $now): void
    {
        $this->now = $now;
    }
}
