<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\StravaExport;
use App\Domain\StravaExports;
use App\Domain\UnreadableFile;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Safe\Exceptions\FilesystemException as SafeFilesystemException;
use Safe\Exceptions\StreamException;
use ZipArchive;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\stream_copy_to_stream;
use function Safe\tempnam;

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
        try {
            $temporary = tempnam(sys_get_temp_dir(), 'strava-export-');
            $source = $this->files->readStream($path);
            $target = fopen($temporary, 'wb');
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);
        } catch (FilesystemException | SafeFilesystemException | StreamException $e) {
            throw new UnreadableFile(sprintf('Cannot read %s: %s', $path, $e->getMessage()), 0, $e);
        }
        $archive = new ZipArchive();
        $opened = $archive->open($temporary, ZipArchive::RDONLY) === true;
        if (!$opened || $archive->locateName('activities.csv') === false) {
            // a temporary file left behind is harmless
            @unlink($temporary); // @phpstan-ignore theCodingMachineSafe.function
            throw new UnreadableFile(sprintf('%s is not a Strava export.', $path));
        }

        return new ZipStravaExport($archive, $temporary);
    }
}
