<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindSummits\Data\SummitsReport;
use App\Application\FindSummits\FindSummits;
use App\Application\ListSummits\ListSummits;
use App\Application\ListSummits\ReadModel\SummitVisitView;
use App\Domain\Activity;
use App\Domain\ActivityFiles;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestActivity;
use App\Tests\TestFit;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The FindSummits use case (features/find_summits.feature). */
final class FindSummitsContext implements Context
{
    private const string START = '2026-12-01T08:00:00Z';

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly ActivityFiles $files,
        private readonly FindSummits $find,
        private readonly ListSummits $summits,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    /** A straight way in 40 steps, a minute each. */
    #[Given('the hub has the :sport activity :garminId recorded from :south, :west to :north, :east')]
    #[Given(
        'the hub has the :sport activity :garminId recorded from :south, :west to :north, :east at :height meters',
    )]
    public function recorded(
        string $sport,
        string $garminId,
        float $south,
        float $west,
        float $north,
        float $east,
        ?float $height = null,
    ): void {
        $points = [];
        for ($i = 0; $i <= 40; $i++) {
            $points[] = [
                'time' => Times::of(self::START)->modify("+$i minutes")->format('c'),
                'lat' => $south + ($north - $south) * $i / 40,
                'lon' => $west + ($east - $west) * $i / 40,
                ...($height === null ? [] : ['alt' => $height]),
            ];
        }
        $this->keep($sport, $garminId, TestFit::of(17, self::START, 2400, 2200.0, 0, $points));
    }

    #[Given('the hub has the :sport activity :garminId with a broken file')]
    public function broken(string $sport, string $garminId): void
    {
        $this->keep($sport, $garminId, 'not a recording');
    }

    #[Given('the hub has the :sport activity :garminId whose file is missing')]
    public function missing(string $sport, string $garminId): void
    {
        $this->keep($sport, $garminId, null);
    }

    #[Given('the summits were looked for')]
    #[When('the summits are looked for')]
    public function find(): void
    {
        $this->lastResult->value = $this->find->run($this->clock->now());
    }

    #[Then('activity :garminId reached :names')]
    public function reached(string $garminId, string $names): void
    {
        Assert::same(implode(', ', $this->namesOf($garminId)), $names);
    }

    #[Then('activity :garminId reached no summit')]
    public function reachedNone(string $garminId): void
    {
        Assert::same($this->namesOf($garminId), []);
    }

    #[Then(':count activity was checked')]
    #[Then(':count activities were checked')]
    public function checked(int $count): void
    {
        Assert::same($this->report()->checked, $count);
    }

    #[Then('the check stopped early')]
    public function stoppedEarly(): void
    {
        Assert::notNull($this->report()->error);
    }

    #[Then(':name was reached :count times')]
    public function reachedTimes(string $name, int $count): void
    {
        $counts = [];
        foreach ($this->summits->all() as $summit) {
            $counts[$summit->name] = $summit->visitCount;
        }
        Assert::same($counts[$name] ?? 0, $count);
    }

    #[Then('only activity :garminId has no known peak around it')]
    public function withoutPeaks(string $garminId): void
    {
        Assert::same($this->summits->withoutPeaksAround(), [$this->activity($garminId)->id->asString()]);
    }

    private function keep(string $sport, string $garminId, ?string $file): void
    {
        $activity = TestActivity::fromGarmin($garminId, self::START, 'Activity ' . $garminId, sport: $sport);
        $this->activities->add($activity);
        if ($file !== null && $activity->filePath !== null) {
            $this->files->write($activity->filePath, $file);
        }
    }

    /** @return list<string> */
    private function namesOf(string $garminId): array
    {
        return array_map(
            static fn (SummitVisitView $v): string => $v->summit->name,
            $this->summits->ofActivity($this->activity($garminId)->id->asString()),
        );
    }

    private function activity(string $garminId): Activity
    {
        return Find::activity($this->activities, $garminId);
    }

    private function report(): SummitsReport
    {
        $report = $this->lastResult->value;
        Assert::isInstanceOf($report, SummitsReport::class);

        return $report;
    }
}
