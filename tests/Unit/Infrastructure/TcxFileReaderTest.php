<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\ActivityFileFormat;
use App\Domain\UnreadableFile;
use App\Infrastructure\TcxFileReader;
use App\Tests\TestTcx;
use PHPUnit\Framework\TestCase;

use function Safe\gzencode;

final class TcxFileReaderTest extends TestCase
{
    public function testReadsTheTrackAndStartsAtTheActivitysId(): void
    {
        $tcx = TestTcx::of('2023-10-07T06:10:00Z', [
            ['time' => '2023-10-07T06:10:05Z', 'lat' => 47.1, 'lon' => 17.9, 'alt' => 312.4, 'hr' => 131, 'cad' => 80,
                'watts' => 210],
            ['time' => '2023-10-07T06:10:06Z'],
        ]);

        $recording = new TcxFileReader()->read($tcx);

        self::assertNull($recording->sport);
        self::assertNull($recording->durationSeconds, "the laps' totals are not read");
        self::assertNull($recording->distanceMeters);
        self::assertSame('2023-10-07T06:10:00+00:00', $recording->startedAt?->format('c'));
        $points = $recording->track->points;
        self::assertCount(2, $points);
        self::assertSame(47.1, $points[0]->latitude);
        self::assertSame(17.9, $points[0]->longitude);
        self::assertSame(312.4, $points[0]->elevationMeters);
        self::assertSame(131, $points[0]->heartRate);
        self::assertSame(80, $points[0]->cadence);
        self::assertSame(210, $points[0]->power);
        self::assertNull($points[1]->latitude, 'a point without a position (indoors)');
        self::assertSame('2023-10-07T06:10:06+00:00', $points[1]->time->format('c'));
    }

    public function testWithoutAnIdItStartsAtTheFirstPoint(): void
    {
        $recording = new TcxFileReader()->read(TestTcx::of(null, [['time' => '2023-10-07T06:10:05Z']]));

        self::assertSame('2023-10-07T06:10:05+00:00', $recording->startedAt?->format('c'));
    }

    public function testReadsAGzippedFile(): void
    {
        $reader = new TcxFileReader();
        $tcx = TestTcx::of('2023-10-07T06:10:00Z', [['time' => '2023-10-07T06:10:05Z']]);

        self::assertCount(1, $reader->read(gzencode($tcx))->track->points);
        self::assertSame(ActivityFileFormat::Tcx, $reader->formatOf(gzencode($tcx)));
        self::assertSame('2023-10-07T06:10:00+00:00', $reader->startOf($tcx)?->format('c'));
    }

    public function testAGpxFileIsNotTcx(): void
    {
        $this->expectException(UnreadableFile::class);
        new TcxFileReader()->read('<?xml version="1.0"?><gpx/>');
    }
}
