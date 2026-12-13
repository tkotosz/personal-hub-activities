<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityFiles;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use RuntimeException;

/**
 * The original files through Flysystem. Which storage is behind it is the container's choice
 * (config/services.yaml): the hub's files service through `tkotosz/personal-hub-flysystem` once
 * that adapter exists, a local folder until then, memory in the tests.
 */
final readonly class FlysystemActivityFiles implements ActivityFiles
{
    public function __construct(private FilesystemOperator $files)
    {
    }

    public function write(string $path, string $contents): void
    {
        try {
            $this->files->write($path, $contents);
        } catch (FilesystemException $e) {
            throw new RuntimeException(sprintf('Cannot write %s: %s', $path, $e->getMessage()), 0, $e);
        }
    }

    public function read(string $path): string
    {
        try {
            return $this->files->read($path);
        } catch (FilesystemException $e) {
            throw new RuntimeException(sprintf('Cannot read %s: %s', $path, $e->getMessage()), 0, $e);
        }
    }

    public function delete(string $path): void
    {
        try {
            $this->files->delete($path);
        } catch (FilesystemException $e) {
            throw new RuntimeException(sprintf('Cannot delete %s: %s', $path, $e->getMessage()), 0, $e);
        }
    }

    public function exists(string $path): bool
    {
        try {
            return $this->files->fileExists($path);
        } catch (FilesystemException $e) {
            throw new RuntimeException(sprintf('Cannot look for %s: %s', $path, $e->getMessage()), 0, $e);
        }
    }
}
