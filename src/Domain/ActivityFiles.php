<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The original files, kept permanently in the hub's files (Google Drive), under the shared
 * `activities/` folder; read back when a track is asked for.
 */
interface ActivityFiles
{
    /** @throws RuntimeException when the file cannot be written */
    public function write(string $path, string $contents): void;

    /** @throws RuntimeException when the file is missing or cannot be read */
    public function read(string $path): string;

    public function exists(string $path): bool;

    /**
     * Deletes the file; a file already gone is fine.
     *
     * @throws RuntimeException when the file cannot be deleted
     */
    public function delete(string $path): void;
}
