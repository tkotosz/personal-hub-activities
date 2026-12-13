<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\RequestPacer;
use PHPUnit\Framework\TestCase;

final class RequestPacerTest extends TestCase
{
    public function testKeepsTheGapBetweenRequests(): void
    {
        $pacer = new RequestPacer(50);
        $start = microtime(true);
        $pacer->wait();
        $pacer->wait();
        $pacer->wait();

        self::assertGreaterThanOrEqual(0.1, microtime(true) - $start, 'two gaps of 50 ms');
    }

    public function testNoGapWaitsForNothing(): void
    {
        $pacer = new RequestPacer(0);
        $start = microtime(true);
        $pacer->wait();
        $pacer->wait();

        self::assertLessThan(0.01, microtime(true) - $start);
    }
}
