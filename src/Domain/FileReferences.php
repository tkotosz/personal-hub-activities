<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The hub's files ids of original files: an activity points to its file as a files `File`
 * (federation), which the gateways fill in from the files service.
 */
interface FileReferences
{
    /** The files id of the file at this path in the hub's files; null when there is none (or the
     * files are kept elsewhere, as on a local folder). */
    public function idOf(string $path): ?string;
}
