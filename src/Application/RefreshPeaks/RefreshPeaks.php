<?php

declare(strict_types=1);

namespace App\Application\RefreshPeaks;

use App\Application\RefreshPeaks\Data\PeaksReport;
use App\Domain\Peaks;
use App\Domain\PeakSource;
use App\Domain\PeaksUnavailable;
use App\Domain\Transaction;
use DateInterval;
use DateTimeImmutable;

/**
 * Keeps the peaks and passes of the owner's countries (the setting PEAK_COUNTRIES) as the map has
 * them: each country is read whole when it was never read, and again after 30 days. Whole countries
 * are asked for, so where the owner was is never sent anywhere.
 *
 * The map's server is a public one that is often busy: the first country it does not give ends the
 * run, and the next run asks again: soon when the server was busy, else an hour later. The peaks
 * kept so far stay. A list less than half as long as the last one is taken for a broken answer and
 * not kept.
 */
final readonly class RefreshPeaks
{
    private const string AGAIN_AFTER = 'P30D';

    /** @param list<string> $countries ISO codes */
    public function __construct(
        private PeakSource $source,
        private Peaks $peaks,
        private Transaction $transaction,
        private array $countries,
    ) {
    }

    public function run(DateTimeImmutable $now): PeaksReport
    {
        $refreshed = [];
        foreach ($this->countries as $country) {
            $last = $this->peaks->refreshedAt($country);
            if ($last !== null && $last > $now->sub(new DateInterval(self::AGAIN_AFTER))) {
                continue;
            }
            try {
                $peaks = $this->source->peaksOf($country);
            } catch (PeaksUnavailable $e) {
                return new PeaksReport($refreshed, $e->getMessage(), $e->busy);
            }
            if (count($peaks) * 2 < $this->peaks->countOf($country)) {
                return new PeaksReport($refreshed, sprintf(
                    'The map gave only %d peaks for %s, less than half of the last time.',
                    count($peaks),
                    $country,
                ));
            }
            $this->transaction->run(fn () => $this->peaks->refresh($country, $peaks, $now));
            $refreshed[] = $country;
        }

        return new PeaksReport($refreshed, null);
    }
}
