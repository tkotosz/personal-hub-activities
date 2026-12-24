<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Jobs\RefreshPeaksRequested;
use PHPUnit\Framework\TestCase;

final class RefreshPeaksWaitTest extends TestCase
{
    public function testWaitsTwiceAsLongEachTimeAndThenStops(): void
    {
        $waits = [];
        for ($job = new RefreshPeaksRequested(); $job !== null; $job = $job->next()) {
            $waits[] = $job->waitMilliseconds() / 1000;
        }

        self::assertSame([0, 15, 30, 60, 120, 240], $waits);
    }
}
