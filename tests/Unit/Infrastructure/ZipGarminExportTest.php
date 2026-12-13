<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\UnreadableFile;
use App\Infrastructure\ZipGarminExports;
use App\Tests\TestFit;
use App\Tests\TestZip;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;

use function Safe\json_encode;

/** A made-up export laid out as Garmin's are: a list in JSON, the FIT files in ZIPs inside the ZIP. */
final class ZipGarminExportTest extends TestCase
{
    public function testReadsTheActivityListAndEveryFitFileOfTheInnerZips(): void
    {
        $list = [['summarizedActivitiesExport' => [
            [
                'activityId' => 201,
                'name' => 'Morning Ride',
                'activityType' => 'road_biking',
                'startTimeGmt' => 1714546800000.0,
                'duration' => 3_600_000.0,
                'distance' => 2_500_000.0,
                'elevationGain' => 15_000.0,
            ],
            ['activityId' => 'not a number', 'name' => 'Broken', 'startTimeGmt' => 1.0],
        ]]];
        $fit = TestFit::of(2, '2024-05-01T07:00:00Z', 60, 100.0, 0, [['time' => '2024-05-01T07:00:00Z']]);
        $files = new Filesystem(new InMemoryFilesystemAdapter());
        $files->write('uploads/garmin.zip', TestZip::of([
            'DI_CONNECT/DI-Connect-Fitness/someone_0_summarizedActivities.json' => json_encode($list),
            'DI_CONNECT/DI-Connect-Uploaded-Files/UploadedFiles_0-_Part1.zip' => TestZip::of([
                'someone_1.fit' => $fit,
                'someone_2.fit' => 'not a fit file, still a file',
                'notes.txt' => 'not a .fit name',
            ]),
            'DI_CONNECT/DI-Connect-Health-Uploaded-Files/Health_UploadedFiles_ECG_1.zip' => TestZip::of([
                'ECG_1.fit' => 'an ECG recording',
            ]),
        ]));

        $export = new ZipGarminExports($files)->open('uploads/garmin.zip');
        $activities = iterator_to_array($export->activities(), false);
        $fitFiles = iterator_to_array($export->fitFiles(), false);
        $export->close();

        self::assertCount(1, $activities, 'an entry in an unexpected shape is left out');
        self::assertSame('201', $activities[0]->id->asString());
        self::assertSame('Morning Ride', $activities[0]->name->asString());
        self::assertSame('road_biking', $activities[0]->sport->asString());
        self::assertSame('2024-05-01T07:00:00+00:00', $activities[0]->startedAt->format('c'));
        self::assertSame(3600, $activities[0]->durationSeconds, 'milliseconds in the list');
        self::assertSame(25000.0, $activities[0]->distanceMeters, 'centimetres in the list');
        self::assertSame(150.0, $activities[0]->elevationGainMeters, 'centimetres in the list');
        self::assertSame(
            [$fit, 'not a fit file, still a file'],
            $fitFiles,
            'the uploaded files only, not the ECG ones',
        );
    }

    public function testAZipWithoutAnActivityListIsNotAnExport(): void
    {
        $files = new Filesystem(new InMemoryFilesystemAdapter());
        $files->write('x.zip', TestZip::of(['activities.csv' => 'a Strava export']));
        $this->expectException(UnreadableFile::class);
        new ZipGarminExports($files)->open('x.zip');
    }
}
