<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Garmin;
use App\Domain\GarminActivity;
use App\Domain\GarminActivityId;
use App\Domain\GarminUnavailable;

/** Garmin as the tests set it up: its activity list (newest first) and their files. */
final class FakeGarmin implements Garmin
{
    /** @var array<string, GarminActivity> by Garmin id */
    private array $activities = [];
    /** @var array<string, string> by Garmin id */
    private array $files = [];
    private ?string $failure = null;
    public int $downloads = 0;

    public function has(GarminActivity $activity, string $file = 'FIT'): void
    {
        $this->activities[$activity->id->asString()] = $activity;
        $this->files[$activity->id->asString()] = $file;
    }

    public function failsWith(string $reason): void
    {
        $this->failure = $reason;
    }

    public function activities(): iterable
    {
        if ($this->failure !== null) {
            throw new GarminUnavailable($this->failure);
        }
        $all = array_values($this->activities);
        usort($all, static fn (GarminActivity $a, GarminActivity $b): int => $b->startedAt <=> $a->startedAt);

        return $all;
    }

    public function originalFile(GarminActivityId $id): string
    {
        $this->downloads++;

        return $this->files[$id->asString()] ?? throw new GarminUnavailable('No such activity on Garmin.');
    }
}
