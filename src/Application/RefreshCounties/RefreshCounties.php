<?php

declare(strict_types=1);

namespace App\Application\RefreshCounties;

use App\Application\RefreshTowns\Data\TownsReport;
use App\Domain\Counties;
use App\Domain\CountySource;
use App\Domain\TownsUnavailable;
use App\Domain\Transaction;
use DateInterval;
use DateTimeImmutable;

/**
 * Keeps the counties of the owner's countries as the map has them, to draw them around the towns:
 * read and read again as the towns are (RefreshTowns). Nothing waits for them.
 */
final readonly class RefreshCounties
{
    private const string AGAIN_AFTER = 'P30D';

    /** @param list<string> $countries ISO codes */
    public function __construct(
        private CountySource $source,
        private Counties $counties,
        private Transaction $transaction,
        private array $countries,
    ) {
    }

    public function run(DateTimeImmutable $now): TownsReport
    {
        $refreshed = [];
        foreach ($this->countries as $country) {
            $last = $this->counties->refreshedAt($country);
            if ($last !== null && $last > $now->sub(new DateInterval(self::AGAIN_AFTER))) {
                continue;
            }
            try {
                $found = $this->source->countiesOf($country);
            } catch (TownsUnavailable $e) {
                return new TownsReport($refreshed, $e->getMessage(), $e->busy);
            }
            if ($found === [] && $this->counties->of($country) !== []) {
                return new TownsReport($refreshed, sprintf('The map gave no counties for %s any more.', $country));
            }
            $this->transaction->run(fn () => $this->counties->refresh($country, $found, $now));
            $refreshed[] = $country;
        }

        return new TownsReport($refreshed, null);
    }
}
