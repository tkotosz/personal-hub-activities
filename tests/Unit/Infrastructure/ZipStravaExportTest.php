<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\UnreadableFile;
use App\Infrastructure\ZipStravaExports;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/** A made-up export laid out as Strava's are (duplicate column names included). */
final class ZipStravaExportTest extends TestCase
{
    public function testReadsTheRowsAndTheFilesTheyName(): void
    {
        $csv = "Activity ID,Activity Date,Activity Name,Activity Type,Activity Description,Elapsed Time,Filename,Elapsed Time\n"
            . "111,\"Nov 20, 2023, 6:42:13 AM\",Morning loop,Ride,\"Windy, cold\",3600,activities/111.fit.gz,3601\n"
            . "222,\"Dec 1, 2023, 5:05:00 PM\",Evening run,Run,,1800,,1800\n"
            . "333,not a date,Broken,Ride,,1,,1\n";
        $files = new Filesystem(new InMemoryFilesystemAdapter());
        $files->write('uploads/export.zip', self::zip(['activities.csv' => $csv, 'activities/111.fit.gz' => 'GZ']));

        $export = new ZipStravaExports($files)->open('uploads/export.zip');
        $rows = iterator_to_array($export->rows(), false);

        self::assertCount(2, $rows, 'a line without a readable date is left out');
        self::assertSame('111', $rows[0]->stravaId);
        self::assertSame('2023-11-20T06:42:13+00:00', $rows[0]->startedAt->format('c'));
        self::assertSame('Morning loop', $rows[0]->name->asString());
        self::assertSame('Windy, cold', $rows[0]->description->asString());
        self::assertSame('activities/111.fit.gz', $rows[0]->fileName);
        self::assertSame('2023-12-01T17:05:00+00:00', $rows[1]->startedAt->format('c'));
        self::assertNull($rows[1]->fileName);
        self::assertSame('GZ', $export->file('activities/111.fit.gz'));
        self::assertNull($export->file('activities/missing.fit'));
        $export->close();
    }

    public function testAZipWithoutActivitiesCsvIsNotAnExport(): void
    {
        $files = new Filesystem(new InMemoryFilesystemAdapter());
        $files->write('x.zip', self::zip(['other.txt' => 'x']));
        $this->expectException(UnreadableFile::class);
        new ZipStravaExports($files)->open('x.zip');
    }

    public function testAMissingFileIsNotAnExport(): void
    {
        $this->expectException(UnreadableFile::class);
        new ZipStravaExports(new Filesystem(new InMemoryFilesystemAdapter()))->open('nowhere.zip');
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
