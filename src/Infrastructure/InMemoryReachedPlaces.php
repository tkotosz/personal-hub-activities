<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\PlaceHistory;
use App\Domain\PlacesReached;
use App\Domain\ReachedPlaces;
use App\Domain\ReachedSummit;
use App\Domain\ReachedTown;

/** For the tests: every activity was looked up, except those a test names. */
final class InMemoryReachedPlaces implements ReachedPlaces
{
    public bool $answers = true;

    /** @var array<string, array<string, ?int>> the summits' heights by their names, by activity id */
    private array $summits = [];
    /** @var array<string, list<string>> the towns' names, by activity id */
    private array $towns = [];
    /** @var array<string, true> by activity id */
    private array $notLookedUp = [];

    public function __construct(private readonly InMemoryActivities $activities)
    {
    }

    /** @param array<string, ?int> $heights by the summits' names, in the order it reached them */
    public function reachedSummits(ActivityId $activity, array $heights): void
    {
        $this->summits[$activity->asString()] = $heights;
    }

    /** @param list<string> $names in the order it went into them */
    public function reachedTowns(ActivityId $activity, array $names): void
    {
        $this->towns[$activity->asString()] = $names;
    }

    public function lookedUp(ActivityId $activity): void
    {
        unset($this->notLookedUp[$activity->asString()]);
    }

    public function notLookedUp(ActivityId $activity): void
    {
        $this->notLookedUp[$activity->asString()] = true;
    }

    public function known(): ?PlaceHistory
    {
        if (!$this->answers) {
            return null;
        }
        $places = $before = [];
        foreach (array_reverse($this->activities->all()) as $activity) {
            $id = $activity->id->asString();
            if (isset($this->notLookedUp[$id])) {
                continue;
            }
            $summits = $towns = [];
            foreach ($this->summits[$id] ?? [] as $name => $height) {
                $summits[] = new ReachedSummit("node/$name", $name, $height, !isset($before["node/$name"]));
                $before["node/$name"] = true;
            }
            foreach ($this->towns[$id] ?? [] as $name) {
                $towns[] = new ReachedTown("relation/$name", $name, !isset($before["relation/$name"]));
                $before["relation/$name"] = true;
            }
            $places[$id] = new PlacesReached($summits, $towns);
        }

        return new PlaceHistory($places);
    }
}
