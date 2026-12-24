<?php

declare(strict_types=1);

namespace App\Application\FindTowns;

use App\Application\FindTowns\Data\TownVisitsReport;
use App\Domain\Activities;
use App\Domain\ActivityFileReader;
use App\Domain\ActivityFiles;
use App\Domain\Area;
use App\Domain\Towns;
use App\Domain\TownsEntered;
use App\Domain\TownVisits;
use App\Domain\Track;
use App\Domain\Transaction;
use App\Domain\UnreadableFile;
use DateTimeImmutable;
use RuntimeException;

/**
 * Finds the towns each activity went into and reached (TownsEntered), from its recorded track and the towns
 * the hub knows. Every activity with a file is checked once, newest first, and again when a town in
 * its area is added, or its border or center changes.
 *
 * Nothing is checked until every country was read once: an activity checked too early would seem to
 * have been in no town, and a later one the first in each.
 *
 * Not checked: virtual rides (their track is on the virtual road, not where the owner was), and
 * skiing on slopes with lifts.
 *
 * An activity file that cannot be read has no towns. Files that do not answer at all end the run:
 * the next one goes on from there.
 */
final readonly class FindTowns
{
    public const int BATCH = 25;
    public const array SPORTS_LEFT_OUT = ['virtual_ride', 'resort_skiing', 'resort_snowboarding'];

    /** @param list<string> $countries ISO codes */
    public function __construct(
        private TownVisits $visits,
        private Activities $activities,
        private ActivityFiles $files,
        private ActivityFileReader $reader,
        private Towns $towns,
        private Transaction $transaction,
        private array $countries,
    ) {
    }

    public function run(DateTimeImmutable $now, int $limit = self::BATCH): TownVisitsReport
    {
        $checked = $found = $unreadable = 0;
        if ($this->countries === [] || array_any($this->countries, $this->isUnread(...))) {
            return new TownVisitsReport($checked, $found, $unreadable, false, null);
        }
        $due = $this->visits->due(self::SPORTS_LEFT_OUT, $limit);
        foreach ($due as $id) {
            $path = $this->activities->get($id)?->filePath;
            if ($path === null) {
                continue;
            }
            try {
                $track = $this->reader->read($this->files->read($path))->track;
            } catch (UnreadableFile) {
                $track = new Track([]);
                $unreadable++;
            } catch (RuntimeException $e) {
                return new TownVisitsReport($checked, $found, $unreadable, false, $e->getMessage());
            }
            $area = Area::of($track);
            $visits = new TownsEntered($area === null ? [] : $this->towns->within($area))->enteredBy($track);
            $this->transaction->run(fn () => $this->visits->record($id, $area, $visits, $now));
            $checked++;
            $found += count($visits);
        }

        return new TownVisitsReport($checked, $found, $unreadable, count($due) === $limit, null);
    }

    private function isUnread(string $country): bool
    {
        return $this->towns->refreshedAt($country) === null;
    }
}
