<?php

declare(strict_types=1);

namespace App\Application\FindSummits;

use App\Application\FindSummits\Data\SummitsReport;
use App\Domain\Activities;
use App\Domain\ActivityFileReader;
use App\Domain\ActivityFiles;
use App\Domain\Area;
use App\Domain\Peaks;
use App\Domain\Summits;
use App\Domain\SummitVisits;
use App\Domain\Track;
use App\Domain\Transaction;
use App\Domain\UnreadableFile;
use DateTimeImmutable;
use RuntimeException;

/**
 * Finds the summits each activity reached (Summits), from its recorded track and the peaks the hub
 * knows. Every activity with a file is checked once, newest first, and again when a peak in its area
 * is added or moved; so a country added later is found in the whole history.
 *
 * Not checked: virtual rides (their track is on the virtual road, not where the owner was), and
 * skiing on slopes with lifts.
 *
 * An activity file that cannot be read has no summits. Files that do not answer at all end the
 * run: the next one goes on from there.
 */
final readonly class FindSummits
{
    public const int BATCH = 25;
    public const array SPORTS_LEFT_OUT = ['virtual_ride', 'resort_skiing', 'resort_snowboarding'];

    public function __construct(
        private SummitVisits $visits,
        private Activities $activities,
        private ActivityFiles $files,
        private ActivityFileReader $reader,
        private Peaks $peaks,
        private Transaction $transaction,
    ) {
    }

    public function run(DateTimeImmutable $now, int $limit = self::BATCH): SummitsReport
    {
        $checked = $found = $unreadable = 0;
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
                return new SummitsReport($checked, $found, $unreadable, false, $e->getMessage());
            }
            $area = Area::of($track);
            $peaks = $area === null ? [] : $this->peaks->within($area->widenedBy(Summits::MARGIN_DEGREES));
            $visits = new Summits($peaks)->reachedBy($track);
            $this->transaction->run(fn () => $this->visits->record($id, $area, $visits, $now));
            $checked++;
            $found += count($visits);
        }

        return new SummitsReport($checked, $found, $unreadable, count($due) === $limit, null);
    }
}
