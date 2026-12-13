<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\ActivityFileFormat;
use App\Domain\UnreadableFile;
use App\Infrastructure\GpxFileReader;
use App\Tests\TestGpx;
use PHPUnit\Framework\TestCase;

use function Safe\gzencode;

final class GpxFileReaderTest extends TestCase
{
    public function testReadsTheTrackAndStartsAtTheFirstPoint(): void
    {
        $gpx = TestGpx::of([
            ['time' => '2023-05-05T14:38:59Z', 'lat' => 46.414517, 'lon' => 20.337461, 'ele' => 78.8, 'hr' => 120,
                'cad' => 85, 'power' => 180],
            ['time' => '2023-05-05T14:39:00.500Z', 'lat' => -33.8688, 'lon' => -151.2093],
        ], metadataTime: '2023-05-05T14:30:00Z');

        $recording = new GpxFileReader()->read($gpx);

        self::assertNull($recording->sport, 'GPX has no sport the hub trusts');
        self::assertNull($recording->durationSeconds);
        self::assertNull($recording->distanceMeters);
        self::assertNull($recording->elevationGainMeters);
        self::assertSame('2023-05-05T14:38:59+00:00', $recording->startedAt?->format('c'));
        $points = $recording->track->points;
        self::assertCount(2, $points);
        self::assertSame(46.414517, $points[0]->latitude);
        self::assertSame(20.337461, $points[0]->longitude);
        self::assertSame(78.8, $points[0]->elevationMeters);
        self::assertSame(120, $points[0]->heartRate);
        self::assertSame(85, $points[0]->cadence);
        self::assertSame(180, $points[0]->power);
        self::assertSame(-33.8688, $points[1]->latitude);
        self::assertNull($points[1]->elevationMeters);
        self::assertNull($points[1]->heartRate);
    }

    public function testAFileWithoutPointsStartsAtItsMetadataTime(): void
    {
        $recording = new GpxFileReader()->read(TestGpx::of([], metadataTime: '2025-05-05T16:00:00Z'));

        self::assertSame('2025-05-05T16:00:00+00:00', $recording->startedAt?->format('c'));
        self::assertSame([], $recording->track->points);
    }

    public function testAPointWithoutATimeIsLeftOut(): void
    {
        $recording = new GpxFileReader()->read(TestGpx::of([
            ['lat' => 1.0, 'lon' => 1.0],
            ['time' => '2023-05-05T14:39:00Z', 'lat' => 2.0, 'lon' => 2.0],
        ]));

        self::assertCount(1, $recording->track->points);
        self::assertSame(2.0, $recording->track->points[0]->latitude);
    }

    public function testReadsAGzippedFile(): void
    {
        $reader = new GpxFileReader();
        $gpx = TestGpx::of([['time' => '2023-05-05T14:38:59Z', 'lat' => 1.0, 'lon' => 1.0]]);

        self::assertCount(1, $reader->read(gzencode($gpx))->track->points);
        self::assertSame($gpx, $reader->plain(gzencode($gpx)));
        self::assertSame(ActivityFileFormat::Gpx, $reader->formatOf(gzencode($gpx)));
        self::assertSame('2023-05-05T14:38:59+00:00', $reader->startOf($gpx)?->format('c'));
    }

    public function testAnotherXmlFileIsNotGpx(): void
    {
        $this->expectException(UnreadableFile::class);
        new GpxFileReader()->read('<?xml version="1.0"?><TrainingCenterDatabase/>');
    }

    public function testBrokenXmlIsUnreadable(): void
    {
        $this->expectException(UnreadableFile::class);
        new GpxFileReader()->read('<gpx><trk><trkseg><trkpt lat="1"');
    }

    public function testAnEmptyFileIsUnreadable(): void
    {
        $this->expectException(UnreadableFile::class);
        new GpxFileReader()->read('');
    }
}
