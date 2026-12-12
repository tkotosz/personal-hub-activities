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

/**
 * One opened export. `activities.csv` has a header line; the columns are found by name (the
 * export repeats some names: the first one counts). Its "Activity Date" is UTC, written like
 * `Nov 20, 2023, 6:42:13 AM`.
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
            $header = fgetcsv($csv, null, ',', '"', '');
            if (!is_array($header)) {
                return;
            }
            $columns = [];
            foreach ($header as $index => $name) {
                $columns[(string) $name] ??= $index;
            }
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
        @unlink($this->temporaryFile);
    }

    /**
     * @param array<int, string|null> $line
     * @param array<string, int> $columns
     */
    private static function row(array $line, array $columns): ?StravaExportRow
    {
        $cell = static fn (string $column): string => (string) ($line[$columns[$column] ?? -1] ?? '');
        $startedAt = self::date($cell('Activity Date'));
        $name = ActivityName::from(mb_substr($cell('Activity Name'), 0, ActivityName::MAX_LENGTH));
        $description = Description::from($cell('Activity Description'));
        if ($cell('Activity ID') === '' || $startedAt === null || $name instanceof InvalidValue || $description instanceof InvalidValue) {
            return null;
        }
        $file = $cell('Filename');

        return new StravaExportRow($cell('Activity ID'), $startedAt, $name, $description, $cell('Activity Type'), $file === '' ? null : $file);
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
