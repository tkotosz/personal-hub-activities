<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\FileReferences;

/** The files are on a local folder, not in the hub's files: no file has a files id. */
final readonly class NoFileReferences implements FileReferences
{
    public function idOf(string $path): ?string
    {
        return null;
    }
}
