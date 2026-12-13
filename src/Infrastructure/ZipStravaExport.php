<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityName;
use App\Domain\Description;
use App\Domain\InvalidValue;
use App\Domain\StravaExport;
use App\Domain\StravaExportRow;
use App\Domain\UnreadableFile;
use DateTimeImmutable;
use DateTimeZone;
use ZipArchive;

use function Safe\fclose;

/**
 * One opened export. `activities.csv` has a header line; the columns are found by name. The
 * export repeats some names, and which one is meant is said where it is read: of the two
 * "Distance" columns the first is in kilometers (rounded), the second in meters; otherwise the
 * first one counts. Its "Activity Date" is UTC, written like `Nov 20, 2023, 6:42:13 AM`.
 */
final readonly class ZipStravaExport implements StravaExport
{
    public function __construct(
        private ZipArchive $archive,
        private string $temporaryFile,
    ) {
    }

    public function rows(): iterable
    {
        $csv = $this->archive->getStream('activities.csv');
        if ($csv === false) {
            throw new UnreadableFile('The export has no activities.csv.');
        }
        try {
            // fgetcsv() gives false at the end of the file: an answer, not a failure
            $header = fgetcsv($csv, null, ',', '"', ''); // @phpstan-ignore theCodingMachineSafe.function
            if (!is_array($header)) {
                return;
            }
            $columns = [];
            foreach ($header as $index => $name) {
                $columns[$name ?? ''][] = $index;
            }
            // @phpstan-ignore theCodingMachineSafe.function
            while (($line = fgetcsv($csv, null, ',', '"', '')) !== false) {
                $row = self::row($line, $columns);
                if ($row !== null) {
                    yield $row;
                }
            }
        } finally {
            fclose($csv);
        }
    }

    public function file(string $name): ?string
    {
        $contents = $this->archive->getFromName(ltrim($name, '/'));

        return is_string($contents) ? $contents : null;
    }

    public function close(): void
    {
        $this->archive->close();
        // a temporary file left behind is harmless; failing the import for it is not
        @unlink($this->temporaryFile); // @phpstan-ignore theCodingMachineSafe.function
    }

    /**
     * @param array<int, string|null> $line
     * @param array<string, list<int>> $columns every column's positions, in header order
     */
    private static function row(array $line, array $columns): ?StravaExportRow
    {
        // the column of that name (the first, or the given one of its repeats)
        $cell = static fn (string $column, int $occurrence = 0): string
            => $line[$columns[$column][$occurrence] ?? -1] ?? '';
        $startedAt = self::date($cell('Activity Date'));
        $name = ActivityName::from(mb_substr($cell('Activity Name'), 0, ActivityName::MAX_LENGTH));
        $description = Description::from($cell('Activity Description'));
        $invalid = $name instanceof InvalidValue || $description instanceof InvalidValue;
        if ($cell('Activity ID') === '' || $startedAt === null || $invalid) {
            return null;
        }
        $file = $cell('Filename');
        $elapsed = self::number($cell('Elapsed Time'));

        return new StravaExportRow(
            $cell('Activity ID'),
            $startedAt,
            $name,
            $description,
            $cell('Activity Type'),
            $file === '' ? null : $file,
            $elapsed === null ? null : (int) round($elapsed),
            self::number($cell('Distance', 1)),
            self::number($cell('Elevation Gain')),
        );
    }

    private static function number(string $value): ?float
    {
        $value = trim($value);

        return is_numeric($value) ? (float) $value : null;
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        foreach (['M j, Y, g:i:s A', 'M j, Y, H:i:s', 'Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
            if ($date !== false) {
                return $date;
            }
        }

        return null;
    }
}
