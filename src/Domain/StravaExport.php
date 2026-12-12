<?php

declare(strict_types=1);

namespace App\Domain;

/** One opened export: its activity list (`activities.csv`) and the files it names. */
interface StravaExport
{
    /** @return iterable<StravaExportRow> */
    public function rows(): iterable;

    /** The file a row names, decompressed (`.gz`); null when the export does not have it. */
    public function file(string $name): ?string;

    public function close(): void;
}
