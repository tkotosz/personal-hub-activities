<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\ActivityFileFormat;
use App\Domain\UnreadableFile;
use App\Infrastructure\FileReaderByFormat;
use App\Infrastructure\FitFileReader;
use App\Infrastructure\GpxFileReader;
use App\Infrastructure\TcxFileReader;
use App\Tests\TestFit;
use App\Tests\TestGpx;
use App\Tests\TestTcx;
use PHPUnit\Framework\TestCase;

use function Safe\gzencode;

final class FileReaderByFormatTest extends TestCase
{
    public function testTellsTheFormatFromTheContents(): void
    {
        $reader = self::reader();
        $fit = TestFit::of(2, '2026-11-20T06:42:13Z', 60, 100.0, 0, [['time' => '2026-11-20T06:42:13Z']]);
        $gpx = TestGpx::of([['time' => '2023-05-05T14:38:59Z']]);
        $tcx = TestTcx::of('2023-10-07T06:10:00Z', []);

        self::assertSame(ActivityFileFormat::Fit, $reader->formatOf($fit));
        self::assertSame(ActivityFileFormat::Fit, $reader->formatOf(gzencode($fit)));
        self::assertSame(ActivityFileFormat::Gpx, $reader->formatOf($gpx));
        self::assertSame(ActivityFileFormat::Gpx, $reader->formatOf(gzencode($gpx)));
        self::assertSame(ActivityFileFormat::Tcx, $reader->formatOf($tcx));
    }

    public function testReadsEachFormatWithItsReader(): void
    {
        $reader = self::reader();

        $fit = $reader->read(
            TestFit::of(2, '2026-11-20T06:42:13Z', 60, 100.0, 0, [['time' => '2026-11-20T06:42:13Z']]),
        );
        $gpx = $reader->read(TestGpx::of([['time' => '2023-05-05T14:38:59Z'], ['time' => '2023-05-05T14:39:00Z']]));
        $tcx = $reader->read(TestTcx::of('2023-10-07T06:10:00Z', [['time' => '2023-10-07T06:10:05Z']]));

        self::assertSame(60, $fit->durationSeconds, 'a FIT file has its own summary');
        self::assertCount(2, $gpx->track->points);
        self::assertSame('2023-10-07T06:10:00+00:00', $tcx->startedAt?->format('c'));
    }

    public function testSomethingElseIsNotAnActivityFile(): void
    {
        $reader = self::reader();
        foreach (['<?xml version="1.0"?><kml/>', 'GZ', "\x89PNG\r\n\x1a\n"] as $contents) {
            try {
                $reader->formatOf($contents);
                self::fail('read as an activity file: ' . $contents);
            } catch (UnreadableFile $e) {
                self::assertSame('Not an activity file (FIT, GPX or TCX).', $e->getMessage());
            }
        }
    }

    private static function reader(): FileReaderByFormat
    {
        return new FileReaderByFormat(new FitFileReader(), new GpxFileReader(), new TcxFileReader());
    }
}
