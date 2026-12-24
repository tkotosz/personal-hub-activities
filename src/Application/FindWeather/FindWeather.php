<?php

declare(strict_types=1);

namespace App\Application\FindWeather;

use App\Application\FindWeather\Data\WeatherReport;
use App\Domain\Activities;
use App\Domain\ActivityFileReader;
use App\Domain\ActivityFiles;
use App\Domain\ActivityId;
use App\Domain\ActivityWeather;
use App\Domain\ActivityWeathers;
use App\Domain\PastWeather;
use App\Domain\UnreadableFile;
use App\Domain\WeatherPoint;
use App\Domain\WeatherUnavailable;
use DateInterval;
use DateTimeImmutable;
use RuntimeException;

/**
 * Looks up the weather each activity had, once: at its start, every half an hour and its end, each
 * where the owner was at the time (WeatherPoint), made into one (ActivityWeather). Newest first, so
 * an activity that just came in goes before the history.
 *
 * Not looked up: virtual rides, whose track is on the virtual road. An activity without positions
 * (indoors), or with a file that cannot be read, has no weather.
 *
 * When the source fails, the run ends, and that activity waits RETRY_AFTER. The next batch, a minute
 * later, goes on with the others, so one that fails holds up nothing. While the source is down,
 * that is one request a minute, until all of them wait.
 */
final readonly class FindWeather
{
    /** At most 12 points each: a batch a minute stays far below what the source allows (600). */
    public const int BATCH = 10;
    public const array SPORTS_LEFT_OUT = ['virtual_ride'];
    /** A little under an hour, so the hourly run finds it due. */
    private const string RETRY_AFTER = 'PT50M';

    public function __construct(
        private ActivityWeathers $weathers,
        private Activities $activities,
        private ActivityFiles $files,
        private ActivityFileReader $reader,
        private PastWeather $past,
    ) {
    }

    public function run(DateTimeImmutable $now, int $limit = self::BATCH): WeatherReport
    {
        $found = $without = 0;
        $due = $this->weathers->due(self::SPORTS_LEFT_OUT, $now, $limit);
        foreach ($due as $id) {
            try {
                $weather = $this->weatherOf($id);
            } catch (WeatherUnavailable $e) {
                $this->weathers->retryAfter($id, $now->add(new DateInterval(self::RETRY_AFTER)));

                $others = count($due) === $limit || count($due) > $found + $without + 1;

                return new WeatherReport($found, $without, $others, $e->getMessage());
            } catch (RuntimeException $e) {
                // the files do not answer: the next run starts here again
                return new WeatherReport($found, $without, false, $e->getMessage());
            }
            $this->weathers->record($id, $weather);
            $weather === null ? $without++ : $found++;
        }

        return new WeatherReport($found, $without, count($due) === $limit, null);
    }

    private function weatherOf(ActivityId $id): ?ActivityWeather
    {
        $path = $this->activities->get($id)?->filePath;
        if ($path === null) {
            return null;
        }
        $contents = $this->files->read($path);
        try {
            $points = WeatherPoint::along($this->reader->read($contents)->track);
        } catch (UnreadableFile) {
            return null;
        }
        $known = $points === [] ? [] : $this->past->at($points);

        return $known === [] ? null : ActivityWeather::of($known);
    }
}
