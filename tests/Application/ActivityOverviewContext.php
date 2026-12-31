<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ActivityOverview\ActivityOverview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Infrastructure\InMemoryActivities;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The ActivityOverview use case (features/activity_overview.feature). */
final class ActivityOverviewContext implements Context
{
    /** @var list<OverviewRow> */
    private array $given = [];
    /** @var ?list<string> of the one activity asked for */
    private ?array $route = null;

    public function __construct(
        private readonly ActivityOverview $overview,
        private readonly InMemoryActivities $activities,
    ) {
    }

    #[When('the owner asks for all activities at once')]
    public function all(): void
    {
        $this->given = $this->overview->run(withRoutes: false);
    }

    #[When('the owner asks for all activities at once, with their routes')]
    public function allWithRoutes(): void
    {
        $this->given = $this->overview->run(withRoutes: true);
    }

    #[When('the owner asks for the route of activity :garminId')]
    public function routeOf(string $garminId): void
    {
        $this->route = $this->overview->routeOf(Find::activity($this->activities, $garminId)->id);
    }

    #[Then('its route is :route')]
    public function routeIs(string $route): void
    {
        Assert::same(Places::ofRoute($this->route ?? []), $route);
    }

    #[Then('all of these are given:')]
    public function givenAre(TableNode $expected): void
    {
        $actual = array_map(static fn (OverviewRow $row): array => [
            'name' => $row->name,
            'sport' => $row->sport,
            'started' => $row->startedAt->format('Y-m-d H:i'),
            'km' => (string) round($row->distanceMeters / 1000, 1),
            'hours' => (string) round($row->durationSeconds / 3600, 1),
            'climb' => (string) round($row->elevationGainMeters ?? 0.0),
        ], $this->given);
        Assert::same($actual, $expected->getColumnsHash());
    }

    #[Then(':name is given from :start to :end')]
    public function givenFromTo(string $name, string $start, string $end): void
    {
        $ends = $this->named($name)->ends;
        Assert::notNull($ends);
        Assert::same([Places::of($ends->start), Places::of($ends->end)], [$start, $end]);
    }

    #[Then(':name is given with the route :route')]
    public function givenWithRoute(string $name, string $route): void
    {
        Assert::same(Places::ofRoute($this->named($name)->route ?? []), $route);
    }

    #[Then(':name is given with an empty route')]
    public function givenWithEmptyRoute(string $name): void
    {
        Assert::same($this->named($name)->route, []);
    }

    #[Then(':name is given without a route')]
    public function givenWithoutRoute(string $name): void
    {
        Assert::null($this->named($name)->route);
    }

    #[Then(':name is given as over at :time')]
    public function givenAsOverAt(string $name, string $time): void
    {
        Assert::eq($this->named($name)->endedAt, Times::of($time));
    }

    #[Then(':name is given without the time it was over')]
    public function givenWithoutEndedAt(string $name): void
    {
        Assert::null($this->named($name)->endedAt);
    }

    private function named(string $name): OverviewRow
    {
        $row = array_find($this->given, static fn (OverviewRow $row): bool => $row->name === $name);
        Assert::notNull($row, sprintf('"%s" is not given.', $name));

        return $row;
    }
}
