<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\UnreadableFile;
use App\Infrastructure\FitFileReader;
use App\Tests\TestFit;
use PHPUnit\Framework\TestCase;

use function Safe\gzencode;

final class FitFileReaderTest extends TestCase
{
    public function testReadsTheSessionAndTheTrack(): void
    {
        $fit = TestFit::of(2, '2026-11-20T06:42:13Z', 3725, 41234.56, 512, [
            ['time' => '2026-11-20T06:42:13Z', 'lat' => 47.4979, 'lon' => 19.0402, 'alt' => 105.2, 'hr' => 98],
            ['time' => '2026-11-20T06:42:14Z', 'lat' => -33.8688, 'lon' => -151.2093, 'alt' => -12.4, 'hr' => 101],
            ['time' => '2026-11-20T06:42:16Z'],
        ]);

        $recording = new FitFileReader()->read($fit);

        self::assertSame('cycling', $recording->sport?->asString());
        self::assertSame('2026-11-20T06:42:13+00:00', $recording->startedAt?->format('c'));
        self::assertSame(3725, $recording->durationSeconds);
        self::assertSame(41234.56, $recording->distanceMeters);
        self::assertSame(512.0, $recording->elevationGainMeters);
        $points = $recording->track->points;
        self::assertCount(3, $points);
        self::assertEqualsWithDelta(47.4979, $points[0]->latitude, 0.000001);
        self::assertEqualsWithDelta(19.0402, $points[0]->longitude, 0.000001);
        self::assertSame(105.2, $points[0]->elevationMeters);
        self::assertSame(98, $points[0]->heartRate);
        self::assertEqualsWithDelta(-33.8688, $points[1]->latitude, 0.000001);
        self::assertEqualsWithDelta(-151.2093, $points[1]->longitude, 0.000001);
        self::assertSame(-12.4, $points[1]->elevationMeters);
        self::assertNull($points[2]->latitude, 'an invalid value is no value');
        self::assertNull($points[2]->heartRate);
        self::assertSame('2026-11-20T06:42:16+00:00', $points[2]->time->format('c'));
    }

    public function testWhatWasVirtualIsSaidByTheSubSport(): void
    {
        $sport = static fn (int $sport, int $subSport): ?string => new FitFileReader()->read(TestFit::of(
            $sport,
            '2026-11-20T06:42:13Z',
            60,
            100.0,
            0,
            [],
            subSport: $subSport,
        ))->sport?->asString();

        self::assertSame('virtual_ride', $sport(2, 58));
        self::assertSame('virtual_run', $sport(1, 58));
        self::assertSame('virtual_rowing', $sport(15, 58));
        self::assertSame('virtual_activity', $sport(0xFF, 58));
        // on a trainer, which is another matter: it has no track
        self::assertSame('cycling', $sport(2, 6));
    }

    public function testCompressedTimestampsCountFromTheLastFullOne(): void
    {
        $fit = TestFit::of(1, '2026-11-20T06:42:00Z', 60, 100.0, 0, [
            ['time' => '2026-11-20T06:42:30Z', 'lat' => 1.0, 'lon' => 1.0],
            ['time' => '2026-11-20T06:42:31Z', 'lat' => 1.0, 'lon' => 1.0],
            // the 5-bit offset rolls over here
            ['time' => '2026-11-20T06:42:40Z', 'lat' => 1.0, 'lon' => 1.0],
        ], compressTimes: true);

        $times = array_map(
            static fn ($p): string => $p->time->format('H:i:s'),
            new FitFileReader()->read($fit)->track->points,
        );

        self::assertSame(['06:42:30', '06:42:31', '06:42:40'], $times);
    }

    public function testAGzippedFileIsUnpackedFirst(): void
    {
        $fit = TestFit::of(11, '2026-11-20T06:42:00Z', 60, 100.0, 0, [['time' => '2026-11-20T06:42:00Z']]);

        self::assertSame('walking', new FitFileReader()->read(gzencode($fit))->sport?->asString());
    }

    public function testTheStartOfAnActivityFileComesFromItsFileId(): void
    {
        $fit = TestFit::of(2, '2026-11-20T06:42:13Z', 60, 100.0, 0, [['time' => '2026-11-20T06:42:13Z']]);
        $reader = new FitFileReader();

        self::assertSame(
            '2026-11-20T06:42:10+00:00',
            $reader->startOf(TestFit::withFileId($fit, '2026-11-20T06:42:10Z'))?->format('c'),
        );
        self::assertSame(
            '2026-11-20T06:42:10+00:00',
            $reader->startOf(gzencode(TestFit::withFileId($fit, '2026-11-20T06:42:10Z')))?->format('c'),
            'a gzipped file too',
        );
        self::assertNull($reader->startOf(TestFit::withFileId($fit, '2026-11-20T06:42:10Z', 32)), 'a monitoring file');
        self::assertNull($reader->startOf($fit), 'no file_id first: not a file a device wrote');
        self::assertCount(
            1,
            $reader->read(TestFit::withFileId($fit, '2026-11-20T06:42:10Z'))->track->points,
            'the full read skips the file_id message',
        );
    }

    public function testRefusesWhatIsNotAFitFile(): void
    {
        $this->expectException(UnreadableFile::class);
        new FitFileReader()->read('<gpx></gpx>');
    }

    public function testRefusesAFileCutInTheMiddleOfAMessage(): void
    {
        $fit = TestFit::of(2, '2026-11-20T06:42:13Z', 60, 100.0, 0, [['time' => '2026-11-20T06:42:13Z']]);
        $this->expectException(UnreadableFile::class);
        new FitFileReader()->read(substr($fit, 0, -12));
    }
}
