<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidValue;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Position;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PeakTest extends TestCase
{
    public function testNeedsAnIdAndAName(): void
    {
        $here = Position::fromTrusted(47.5, 19.0);
        $peak = Peak::from('node/1', PeakKind::Pass, ' Kettle Hill ', null, $here);

        self::assertInstanceOf(Peak::class, $peak);
        self::assertSame('Kettle Hill', $peak->name);
        self::assertInstanceOf(InvalidValue::class, Peak::from('', PeakKind::Peak, 'Kettle Hill', null, $here));
        self::assertInstanceOf(InvalidValue::class, Peak::from('node/1', PeakKind::Peak, '  ', null, $here));
        self::assertInstanceOf(
            InvalidValue::class,
            Peak::from('node/1', PeakKind::Peak, str_repeat('a', 201), null, $here),
        );
        $this->expectException(RuntimeException::class);
        Peak::fromTrusted('node/1', PeakKind::Peak, '', null, $here);
    }

    public function testAPositionIsOnTheMap(): void
    {
        self::assertInstanceOf(Position::class, Position::from(-90.0, 180.0));
        self::assertInstanceOf(InvalidValue::class, Position::from(90.1, 0.0));
        self::assertInstanceOf(InvalidValue::class, Position::from(0.0, -180.1));
    }
}
