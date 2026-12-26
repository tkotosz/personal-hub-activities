<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EncodedLine;
use PHPUnit\Framework\TestCase;

final class EncodedLineTest extends TestCase
{
    public function testWritesTheExampleOfGooglesDocumentation(): void
    {
        self::assertSame(
            '_p~iF~ps|U_ulLnnqC_mqNvxq`@',
            EncodedLine::of([[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]]),
        );
    }

    public function testRoundsEachPlaceNotEachStep(): void
    {
        // each step is 0.4 units: rounded by themselves they would never move
        self::assertSame(
            EncodedLine::of([[0.0, 0.0], [0.0, 0.0], [0.00001, 0.0], [0.00001, 0.0]]),
            EncodedLine::of([[0.0, 0.0], [0.000004, 0.0], [0.000008, 0.0], [0.000012, 0.0]]),
        );
    }
}
