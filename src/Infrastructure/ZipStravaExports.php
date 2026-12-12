<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\StravaExport;
use App\Domain\StravaExports;
use App\Domain\UnreadableFile;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use ZipArchive;

/**
 * Strava's bulk export ZIPs, read from the hub's files: copied to a temporary file (an export is
 * tens of megabytes; ZIP needs random access), opened with ZipArchive.
 */
final readonly class ZipStravaExports implements StravaExports
{
    public function __construct(private FilesystemOperator $files)
    {
    }

    public function open(string $path): StravaExport
    {
        $temporary = tempnam(sys_get_temp_dir(), 'strava-export-');
        if ($temporary === false) {
            throw new UnreadableFile('No temporary file for the export.');
        }
        try {
            $source = $this->files->readStream($path);
            $target = fopen($temporary, 'wb');
            if ($target === false) {
                throw new UnreadableFile('No temporary file for the export.');
            }
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);
        } catch (FilesystemException $e) {
            @unlink($temporary);
            throw new UnreadableFile(sprintf('Cannot read %s: %s', $path, $e->getMessage()), 0, $e);
        }
        $archive = new ZipArchive();
        if ($archive->open($temporary, ZipArchive::RDONLY) !== true || $archive->locateName('activities.csv') === false) {
            @unlink($temporary);
            throw new UnreadableFile(sprintf('%s is not a Strava export (no activities.csv).', $path));
        }

        return new ZipStravaExport($archive, $temporary);
    }
}
