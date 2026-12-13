<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityFiles;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;

/**
 * Keeps a copy of every file read or written in the service's cache volume (`activities-cache`),
 * so a track asked for twice is fetched from Drive once. The cache may be emptied at any time: a
 * file missing there is read from files again. A file is never changed once written (a new
 * recording gets a new path), so a cached copy is never stale.
 */
final readonly class CachedActivityFiles implements ActivityFiles
{
    public function __construct(
        private ActivityFiles $files,
        private FilesystemOperator $cache,
    ) {
    }

    public function write(string $path, string $contents): void
    {
        $this->files->write($path, $contents);
        $this->keep($path, $contents);
    }

    public function read(string $path): string
    {
        try {
            if ($this->cache->fileExists($path)) {
                return $this->cache->read($path);
            }
        } catch (FilesystemException) {
            // a broken cache is only slower: read from files
        }
        $contents = $this->files->read($path);
        $this->keep($path, $contents);

        return $contents;
    }

    public function exists(string $path): bool
    {
        return $this->files->exists($path);
    }

    public function delete(string $path): void
    {
        $this->files->delete($path);
        try {
            $this->cache->delete($path);
        } catch (FilesystemException) {
            // a stale cache entry is never read: nothing points to the path any more
        }
    }

    private function keep(string $path, string $contents): void
    {
        try {
            $this->cache->write($path, $contents);
        } catch (FilesystemException) {
            // a full or read-only cache is only slower
        }
    }
}
