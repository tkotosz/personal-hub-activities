<?php

declare(strict_types=1);

namespace App\Application\RefreshTowns;

use App\Application\RefreshTowns\Data\TownsReport;
use App\Domain\Town;
use App\Domain\Towns;
use App\Domain\TownSource;
use App\Domain\TownsUnavailable;
use App\Domain\Transaction;
use DateInterval;
use DateTimeImmutable;

/**
 * Keeps the towns of the owner's countries (the setting PEAK_COUNTRIES) as the map has them, with
 * their borders: each country is read whole when it was never read, and again after 30 days. Whole
 * countries are asked for, so where the owner was is never sent anywhere.
 *
 * The first country the map does not give ends the run, and the next run asks again: soon when the
 * server was busy, else an hour later. The towns kept so far stay. A list less than half as long as
 * the last one is taken for a broken answer and not kept.
 */
final readonly class RefreshTowns
{
    private const string AGAIN_AFTER = 'P30D';

    /** @param list<string> $countries ISO codes */
    public function __construct(
        private TownSource $source,
        private Towns $towns,
        private Transaction $transaction,
        private array $countries,
    ) {
    }

    public function run(DateTimeImmutable $now): TownsReport
    {
        $refreshed = [];
        foreach ($this->countries as $country) {
            $last = $this->towns->refreshedAt($country);
            if ($last !== null && $last > $now->sub(new DateInterval(self::AGAIN_AFTER))) {
                continue;
            }
            try {
                $this->transaction->run(fn () => $this->towns->refresh($country, $this->townsOf($country), $now));
            } catch (TownsUnavailable $e) {
                return new TownsReport($refreshed, $e->getMessage(), $e->busy);
            }
            $refreshed[] = $country;
        }

        return new TownsReport($refreshed, null);
    }

    /**
     * The map's list, passed on as it comes; it fails at its end when it was too short.
     *
     * @return iterable<Town>
     */
    private function townsOf(string $country): iterable
    {
        $before = $this->towns->countOf($country);
        $count = 0;
        foreach ($this->source->townsOf($country) as $town) {
            $count++;
            yield $town;
        }
        if ($count * 2 < $before) {
            throw new TownsUnavailable(sprintf(
                'The map gave only %d towns for %s, less than half of the last time.',
                $count,
                $country,
            ));
        }
    }
}
