<?php

declare(strict_types=1);

namespace App\Application\ImportStravaExport\Data;

use App\Domain\ActivityFileFormat;
use App\Domain\Recording;

/** A line's activity file from the export: unpacked, its format, and what it recorded. */
final readonly class ExportFile
{
    public function __construct(
        public string $contents,
        public ActivityFileFormat $format,
        public Recording $recording,
    ) {
    }
}
