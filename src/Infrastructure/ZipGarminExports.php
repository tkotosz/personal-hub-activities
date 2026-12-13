<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\GarminExport;
use App\Domain\GarminExports;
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
 * Garmin's account export ZIPs, read from the hub's files: copied to a temporary file (an export
 * is a hundred megabytes or more; ZIP needs random access), opened with ZipArchive.
 */
final readonly class ZipGarminExports implements GarminExports
{
    public function __construct(private FilesystemOperator $files)
    {
    }

    public function open(string $path): GarminExport
    {
        try {
            $temporary = tempnam(sys_get_temp_dir(), 'garmin-export-');
            $source = $this->files->readStream($path);
            $target = fopen($temporary, 'wb');
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);
        } catch (FilesystemException | SafeFilesystemException | StreamException $e) {
            throw new UnreadableFile(sprintf('Cannot read %s: %s', $path, $e->getMessage()), 0, $e);
        }
        $archive = new ZipArchive();
        if ($archive->open($temporary, ZipArchive::RDONLY) !== true || !ZipGarminExport::isOne($archive)) {
            // a temporary file left behind is harmless
            @unlink($temporary); // @phpstan-ignore theCodingMachineSafe.function
            throw new UnreadableFile(sprintf('%s is not a Garmin export.', $path));
        }

        return new ZipGarminExport($archive, $temporary);
    }
}
