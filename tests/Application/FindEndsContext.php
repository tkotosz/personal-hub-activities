<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindEnds\FindEnds;
use App\Domain\ActivityEnds;
use App\Domain\ActivityFiles;
use App\Domain\Position;
use App\Domain\TrackEnds;
use App\Infrastructure\InMemoryActivities;
use App\Tests\TestActivity;
use App\Tests\TestFit;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The FindEnds use case (features/find_ends.feature). */
final class FindEndsContext implements Context
{
    private const string START = '2026-12-12T08:00:00Z';

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly ActivityEnds $ends,
        private readonly ActivityFiles $files,
        private readonly FindEnds $find,
    ) {
    }

    /** A point a minute; "none" is one without a position. */
    #[Given('the hub has activity :garminId recorded through :places')]
    public function recorded(string $garminId, string $places): void
    {
        $points = [];
        foreach (explode('; ', $places) as $minute => $place) {
            $point = ['time' => Times::of('2026-12-12 08:00')->modify("+$minute minutes")->format('c'), 'hr' => 120];
            if ($place !== 'none') {
                [$latitude, $longitude] = explode(',', $place);
                $point += ['lat' => (float) $latitude, 'lon' => (float) $longitude];
            }
            $points[] = $point;
        }
        $this->keep($garminId, TestFit::of(2, self::START, 3600, 20000.0, 0, $points));
    }

    #[Given('the hub has activity :garminId with a broken file')]
    public function broken(string $garminId): void
    {
        $this->keep($garminId, 'not an activity');
    }

    #[When('the starts and ends are looked for')]
    public function find(): void
    {
        $this->find->run();
    }

    #[Then('activity :garminId started at :start and ended at :end')]
    public function went(string $garminId, string $start, string $end): void
    {
        $ends = $this->endsOf($garminId);
        Assert::notNull($ends);
        Assert::same(self::written($ends->start), $start);
        Assert::same(self::written($ends->end), $end);
    }

    #[Then('activity :garminId has no start and end')]
    public function hasNone(string $garminId): void
    {
        Assert::null($this->endsOf($garminId));
    }

    #[Then('no start or end is left to look for')]
    public function noneLeft(): void
    {
        Assert::same($this->ends->due(10), []);
    }

    private function keep(string $garminId, string $contents): void
    {
        $activity = TestActivity::fromGarmin($garminId, self::START, 'Activity ' . $garminId);
        $this->activities->add($activity);
        Assert::notNull($activity->filePath);
        $this->files->write($activity->filePath, $contents);
    }

    private function endsOf(string $garminId): ?TrackEnds
    {
        return $this->ends->of(Find::activity($this->activities, $garminId)->id);
    }

    private static function written(Position $position): string
    {
        return sprintf('%.1f,%.1f', $position->latitude, $position->longitude);
    }
}
