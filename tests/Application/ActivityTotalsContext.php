<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ActivityTotals\ActivityTotals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\ActivityTotals\ReadModel\TotalsRow;
use App\Application\ListActivities\ReadModel\ActivityFilter;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The ActivityTotals use case (features/activity_totals.feature). */
final class ActivityTotalsContext implements Context
{
    public function __construct(
        private readonly ActivityTotals $totals,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner asks for the totals by :group')]
    public function totalsBy(string $group): void
    {
        $this->lastResult->value = $this->totals->run(new ActivityFilter(), TotalsGroup::from($group));
    }

    #[When('the owner asks for the :sport totals from :from by :group')]
    public function sportTotalsFrom(string $sport, string $from, string $group): void
    {
        $this->lastResult->value = $this->totals->run(
            new ActivityFilter(Times::of($from), null, $sport),
            TotalsGroup::from($group),
        );
    }

    #[Then('the totals are:')]
    public function totalsAre(TableNode $expected): void
    {
        $rows = $this->lastResult->value;
        Assert::isList($rows);
        Assert::allIsInstanceOf($rows, TotalsRow::class);
        $actual = array_map(static fn (TotalsRow $row): array => [
            'group' => $row->key,
            'activities' => (string) $row->count,
            'km' => (string) round($row->distanceMeters / 1000, 1),
            'hours' => (string) round($row->durationSeconds / 3600, 1),
            'climb' => (string) round($row->elevationGainMeters),
        ], $rows);
        Assert::same($actual, $expected->getColumnsHash());
    }
}
