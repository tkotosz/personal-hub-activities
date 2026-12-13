<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityName;
use App\Domain\GarminActivity;
use App\Domain\GarminActivityId;
use App\Domain\GarminExport;
use App\Domain\InvalidValue;
use App\Domain\Sport;
use DateTimeImmutable;
use DateTimeZone;
use Safe\Exceptions\JsonException;
use ZipArchive;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\json_decode;
use function Safe\preg_match;
use function Safe\stream_copy_to_stream;
use function Safe\tempnam;

/**
 * One opened Garmin export (as Garmin sends it, 2026):
 *
 * - the activity list: `DI_CONNECT/DI-Connect-Fitness/<account>_<n>_summarizedActivities.json`,
 *   each a JSON array of `{ "summarizedActivitiesExport": [ … ] }`; an activity has `activityId`,
 *   `name`, `activityType` (a type key such as `road_biking`), `startTimeGmt` (epoch
 *   milliseconds), `duration` (milliseconds), `distance` and `elevationGain` (centimetres);
 * - the files: ZIPs inside the ZIP, `DI_CONNECT/DI-Connect-Uploaded-Files/UploadedFiles_<…>.zip`,
 *   holding every FIT file uploaded to the account (activities, but also monitoring and settings
 *   files). Their names do not say which activity they hold.
 */
final readonly class ZipGarminExport implements GarminExport
{
    private const string LIST = '~(^|/)[^/]*_summarizedActivities\.json$~';
    private const string UPLOADED_FILES = '~(^|/)UploadedFiles_[^/]*\.zip$~';

    public function __construct(
        private ZipArchive $archive,
        private string $temporaryFile,
    ) {
    }

    /** Whether an opened ZIP is a Garmin export (it has an activity list). */
    public static function isOne(ZipArchive $archive): bool
    {
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = $archive->getNameIndex($i);
            if (is_string($name) && preg_match(self::LIST, $name) === 1) {
                return true;
            }
        }

        return false;
    }

    public function activities(): iterable
    {
        foreach ($this->entries(self::LIST) as $name) {
            $json = $this->archive->getFromName($name);
            try {
                $parts = is_string($json) ? json_decode($json, true) : null;
            } catch (JsonException) {
                continue;
            }
            foreach (is_array($parts) ? $parts : [] as $part) {
                $list = is_array($part) && is_array($part['summarizedActivitiesExport'] ?? null)
                    ? $part['summarizedActivitiesExport']
                    : [];
                foreach ($list as $item) {
                    $activity = is_array($item) ? self::activity($item) : null;
                    if ($activity !== null) {
                        yield $activity;
                    }
                }
            }
        }
    }

    public function fitFiles(): iterable
    {
        foreach ($this->entries(self::UPLOADED_FILES) as $name) {
            // ZipArchive opens files only: the inner ZIP goes to a temporary file first
            $temporary = tempnam(sys_get_temp_dir(), 'garmin-uploaded-');
            $source = $this->archive->getStream($name);
            if ($source === false) {
                continue;
            }
            $target = fopen($temporary, 'wb');
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);
            $inner = new ZipArchive();
            try {
                if ($inner->open($temporary, ZipArchive::RDONLY) !== true) {
                    continue;
                }
                for ($i = 0; $i < $inner->numFiles; $i++) {
                    $file = $inner->getNameIndex($i);
                    if (is_string($file) && str_ends_with(strtolower($file), '.fit')) {
                        $contents = $inner->getFromIndex($i);
                        if (is_string($contents)) {
                            yield $contents;
                        }
                    }
                }
                $inner->close();
            } finally {
                @unlink($temporary); // @phpstan-ignore theCodingMachineSafe.function
            }
        }
    }

    public function close(): void
    {
        $this->archive->close();
        // a temporary file left behind is harmless; failing the import for it is not
        @unlink($this->temporaryFile); // @phpstan-ignore theCodingMachineSafe.function
    }

    /** @return list<string> the names of the entries matching a pattern */
    private function entries(string $pattern): array
    {
        $names = [];
        for ($i = 0; $i < $this->archive->numFiles; $i++) {
            $name = $this->archive->getNameIndex($i);
            if (is_string($name) && preg_match($pattern, $name) === 1) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /** @param array<mixed> $item */
    private static function activity(array $item): ?GarminActivity
    {
        $id = GarminActivityId::from(is_int($item['activityId'] ?? null) ? (string) $item['activityId'] : '');
        $start = $item['startTimeGmt'] ?? null;
        $rawName = is_string($item['name'] ?? null) && trim($item['name']) !== '' ? $item['name'] : 'Activity';
        $name = ActivityName::from(mb_substr($rawName, 0, ActivityName::MAX_LENGTH));
        if ($id instanceof InvalidValue || $name instanceof InvalidValue || !is_numeric($start)) {
            return null;
        }
        $sport = Sport::from(is_string($item['activityType'] ?? null) ? $item['activityType'] : 'other');
        $startedAt = new DateTimeImmutable('@' . intdiv((int) $start, 1000))->setTimezone(new DateTimeZone('UTC'));

        return new GarminActivity(
            $id,
            $sport instanceof InvalidValue ? Sport::other() : $sport,
            $startedAt,
            (int) round(self::number($item['duration'] ?? null) / 1000),
            self::number($item['distance'] ?? null) / 100,
            is_numeric($item['elevationGain'] ?? null) ? self::number($item['elevationGain']) / 100 : null,
            $name,
            null,
            false,
        );
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
