<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindTowns\Data\TownVisitsReport;
use App\Application\FindTowns\FindTowns;
use App\Application\ListTowns\ListTowns;
use App\Application\ListTowns\ReadModel\TownView;
use App\Application\ListTowns\ReadModel\TownVisitView;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\FrozenClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The FindTowns use case (features/find_towns.feature); the activities are FindSummitsContext's. */
final class FindTownsContext implements Context
{
    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly FindTowns $find,
        private readonly ListTowns $towns,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the towns gone through were looked for')]
    #[When('the towns gone through are looked for')]
    public function find(): void
    {
        $this->lastResult->value = $this->find->run($this->clock->now());
    }

    #[Then('activity :garminId went through :names')]
    public function wentThrough(string $garminId, string $names): void
    {
        Assert::same(implode(', ', $this->namesOf($garminId)), $names);
    }

    #[Then('activity :garminId went through no town')]
    public function wentThroughNone(string $garminId): void
    {
        Assert::same($this->namesOf($garminId), []);
    }

    #[Then('the towns of :count activity were looked for')]
    #[Then('the towns of :count activities were looked for')]
    public function checked(int $count): void
    {
        Assert::same($this->report()->checked, $count);
    }

    #[Then('the search for towns stopped early')]
    public function stoppedEarly(): void
    {
        Assert::notNull($this->report()->error);
    }

    #[Then('the owner was in :name :count times')]
    public function wasIn(string $name, int $count): void
    {
        $counts = [];
        foreach ($this->towns->all() as $town) {
            $counts[$town->name] = $town->visitCount;
        }
        Assert::same($counts[$name] ?? 0, $count);
    }

    #[Then(':names are still to visit')]
    public function stillToVisit(string $names): void
    {
        $passed = array_map(static fn (TownView $t): string => $t->name, $this->towns->passed());
        sort($passed);
        Assert::same(implode(', ', $passed), $names);
    }

    #[Then('no town is still to visit')]
    public function noneToVisit(): void
    {
        Assert::same($this->towns->passed(), []);
    }

    /** @return list<string> */
    private function namesOf(string $garminId): array
    {
        return array_map(
            static fn (TownVisitView $v): string => $v->town->name,
            $this->towns->ofActivity(Find::activity($this->activities, $garminId)->id->asString()),
        );
    }

    private function report(): TownVisitsReport
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, TownVisitsReport::class);

        return $report;
    }
}
