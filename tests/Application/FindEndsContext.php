<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindEnds\FindEnds;
use App\Domain\ActivityFiles;
use App\Domain\Route;
use App\Domain\TrackEnds;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryActivityEnds;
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
        private readonly InMemoryActivityEnds $ends,
        private readonly ActivityFiles $files,
        private readonly FindEnds $find,
    ) {
    }

    /** A point a minute; "none" is one without a position. */
    #[Given('the hub has activity :garminId recorded through :places')]
    public function recorded(string $garminId, string $places): void
    {
        $this->recordedSport('cycling', $garminId, $places);
    }

    #[Given('the hub has the :sport activity :garminId recorded through :places')]
    public function recordedSport(string $sport, string $garminId, string $places, ?string $end = null): void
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
        if ($end !== null) {
            $points[] = ['time' => Times::of($end)->format('c'), 'hr' => 90];
        }
        $this->keep($sport, $garminId, TestFit::of(2, self::START, 3600, 20000.0, 0, $points));
    }

    /** Its timer ran for an hour, as every activity's here: the rest was a pause. */
    #[Given('the hub has activity :garminId recorded through :places, paused, and ended at :end')]
    public function recordedWithPause(string $garminId, string $places, string $end): void
    {
        $this->recordedSport('cycling', $garminId, $places, $end);
    }

    #[Given('the hub has activity :garminId with a broken file')]
    public function broken(string $garminId): void
    {
        $this->keep('cycling', $garminId, 'not an activity');
    }

    #[Given('activity :garminId was read before the time of its end was kept')]
    public function readBefore(string $garminId): void
    {
        $this->find->run();
        $this->ends->forgetEndedAt(Find::activity($this->activities, $garminId)->id);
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
        Assert::same(Places::of($ends->start), $start);
        Assert::same(Places::of($ends->end), $end);
    }

    #[Then('activity :garminId has no start and end')]
    public function hasNone(string $garminId): void
    {
        Assert::null($this->endsOf($garminId));
    }

    #[Then('activity :garminId has the route :route')]
    public function hasRoute(string $garminId, string $route): void
    {
        Assert::same(Places::ofRoute($this->routeOf($garminId)->lines ?? []), $route);
    }

    #[Then('activity :garminId has an empty route')]
    public function hasEmptyRoute(string $garminId): void
    {
        Assert::same($this->routeOf($garminId)?->lines, []);
    }

    #[Then('activity :garminId was over at :time')]
    public function wasOverAt(string $garminId, string $time): void
    {
        Assert::eq($this->ends->endedAt(Find::activity($this->activities, $garminId)->id), Times::of($time));
    }

    #[Then('when activity :garminId was over is not known yet')]
    public function isNotKnownYet(string $garminId): void
    {
        Assert::null($this->ends->endedAt(Find::activity($this->activities, $garminId)->id));
    }

    #[Then('no start or end is left to look for')]
    public function noneLeft(): void
    {
        Assert::same($this->ends->due(10), []);
    }

    private function keep(string $sport, string $garminId, string $contents): void
    {
        $activity = TestActivity::fromGarmin($garminId, self::START, 'Activity ' . $garminId, sport: $sport);
        $this->activities->add($activity);
        Assert::notNull($activity->filePath);
        $this->files->write($activity->filePath, $contents);
    }

    private function endsOf(string $garminId): ?TrackEnds
    {
        return $this->ends->of(Find::activity($this->activities, $garminId)->id);
    }

    private function routeOf(string $garminId): ?Route
    {
        return $this->ends->routeOf(Find::activity($this->activities, $garminId)->id);
    }
}
