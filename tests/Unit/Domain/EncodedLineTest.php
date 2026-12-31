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

    public function testReadsWhatItWrote(): void
    {
        $line = [[38.5, -120.2], [40.7, -120.95], [43.252, -126.453], [-0.00001, 0.0]];

        self::assertSame($line, EncodedLine::read(EncodedLine::of($line)));
        self::assertSame([], EncodedLine::read(''));
    }

    public function testWritesFewerDecimals(): void
    {
        // in units of a tenth of a degree: 385 and -1202, then 22 and -8
        self::assertSame(
            EncodedLine::of([[0.00385, -0.01202], [0.00407, -0.0121]]),
            EncodedLine::of([[38.5, -120.2], [40.7, -121.0]], 1),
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
