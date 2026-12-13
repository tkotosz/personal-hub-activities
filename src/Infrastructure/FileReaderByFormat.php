<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityFileFormat;
use App\Domain\ActivityFileReader;
use App\Domain\Recording;
use App\Domain\UnreadableFile;
use DateTimeImmutable;

/**
 * The activity file reader the service uses: it tells the format from the contents (a FIT header,
 * or an XML root `gpx` or `TrainingCenterDatabase`), not from a file name, and hands the file to
 * that format's reader.
 */
final readonly class FileReaderByFormat implements ActivityFileReader
{
    public function __construct(
        private FitFileReader $fit,
        private GpxFileReader $gpx,
        private TcxFileReader $tcx,
    ) {
    }

    public function read(string $contents): Recording
    {
        return $this->readerFor($contents)->read($contents);
    }

    public function formatOf(string $contents): ActivityFileFormat
    {
        $plain = Gzip::unpacked($contents);
        if (FitFileReader::isFit($plain)) {
            return ActivityFileFormat::Fit;
        }

        return match (XmlFile::rootOf($plain)) {
            'gpx' => ActivityFileFormat::Gpx,
            'TrainingCenterDatabase' => ActivityFileFormat::Tcx,
            default => throw new UnreadableFile('Not an activity file (FIT, GPX or TCX).'),
        };
    }

    public function plain(string $contents): string
    {
        return Gzip::unpacked($contents);
    }

    public function startOf(string $contents): ?DateTimeImmutable
    {
        return $this->readerFor($contents)->startOf($contents);
    }

    private function readerFor(string $contents): ActivityFileReader
    {
        return match ($this->formatOf($contents)) {
            ActivityFileFormat::Fit => $this->fit,
            ActivityFileFormat::Gpx => $this->gpx,
            ActivityFileFormat::Tcx => $this->tcx,
        };
    }
}
