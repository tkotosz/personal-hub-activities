<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListSummits\ListSummits;
use App\Application\ListSummits\ReadModel\PeakView;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The ListSummits use case (features/list_summits.feature). */
final class ListSummitsContext implements Context
{
    public function __construct(private readonly ListSummits $summits)
    {
    }

    #[Then('in :country the peaks :reached are reached and :left are left')]
    public function peaksOf(string $country, string $reached, string $left): void
    {
        $peaks = $this->summits->peaksOf($country);

        Assert::same(self::names($peaks, true), $reached);
        Assert::same(self::names($peaks, false), $left);
    }

    /** @param list<PeakView> $peaks */
    private static function names(array $peaks, bool $isReached): string
    {
        $names = [];
        foreach ($peaks as $view) {
            if ($view->isReached === $isReached) {
                $names[] = $view->peak->name;
            }
        }
        sort($names);

        return implode(', ', $names);
    }
}
