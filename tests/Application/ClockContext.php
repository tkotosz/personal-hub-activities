<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Tests\Fakes\FrozenClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;

final class ClockContext implements Context
{
    public function __construct(private readonly FrozenClock $clock)
    {
    }

    #[Given('it is :time now')]
    public function itIsNow(string $time): void
    {
        $this->clock->setTo(Times::of($time));
    }
}
