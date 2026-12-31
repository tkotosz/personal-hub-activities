<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\ReachedTown;
use App\Domain\ReachedTowns;
use App\Domain\TownHistory;

/** For the tests: every activity was looked up, except those a test names. */
final class InMemoryReachedTowns implements ReachedTowns
{
    public bool $answers = true;

    /** @var array<string, list<string>> the towns' names, by activity id */
    private array $names = [];
    /** @var array<string, true> by activity id */
    private array $notLookedUp = [];

    public function __construct(private readonly InMemoryActivities $activities)
    {
    }

    /** @param list<string> $names in the order it went into them */
    public function lookedUp(ActivityId $activity, array $names): void
    {
        $this->names[$activity->asString()] = $names;
        unset($this->notLookedUp[$activity->asString()]);
    }

    public function notLookedUp(ActivityId $activity): void
    {
        $this->notLookedUp[$activity->asString()] = true;
    }

    public function known(): ?TownHistory
    {
        if (!$this->answers) {
            return null;
        }
        $towns = $before = [];
        foreach (array_reverse($this->activities->all()) as $activity) {
            $id = $activity->id->asString();
            if (isset($this->notLookedUp[$id])) {
                continue;
            }
            $towns[$id] = [];
            foreach ($this->names[$id] ?? [] as $name) {
                $towns[$id][] = new ReachedTown("relation/$name", $name, !isset($before[$name]));
                $before[$name] = true;
            }
        }

        return new TownHistory($towns);
    }
}
