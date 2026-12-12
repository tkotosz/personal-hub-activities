<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\PushTitles\PushTitles;
use PHPUnit\Framework\TestCase;

final class PushTitlesWaitTest extends TestCase
{
    public function testWaitsFifteenMinutesThenDoublesUpToSixHours(): void
    {
        $minutes = array_map(
            static fn (int $attempt): int => PushTitles::wait($attempt)->i + PushTitles::wait($attempt)->h * 60,
            range(1, 8),
        );

        self::assertSame([15, 30, 60, 120, 240, 360, 360, 360], $minutes);
    }
}
