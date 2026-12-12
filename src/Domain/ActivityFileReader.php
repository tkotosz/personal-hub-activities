<?php

declare(strict_types=1);

namespace App\Domain;

/** Reads an original activity file (FIT). */
interface ActivityFileReader
{
    /** @throws UnreadableFile */
    public function read(string $contents): Recording;
}
