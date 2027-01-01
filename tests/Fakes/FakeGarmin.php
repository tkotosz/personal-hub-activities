<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\ActivityName;
use App\Domain\Description;
use App\Domain\Garmin;
use App\Domain\GarminActivity;
use App\Domain\GarminActivityId;
use App\Domain\GarminUnavailable;
use App\Domain\Sport;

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

    public function callIt(string $garminId, string $sport): void
    {
        $listed = $this->activities[$garminId];
        $this->activities[$garminId] = new GarminActivity(
            $listed->id,
            Sport::fromTrusted($sport),
            $listed->startedAt,
            $listed->durationSeconds,
            $listed->distanceMeters,
            $listed->elevationGainMeters,
            $listed->name,
            $listed->description,
            $listed->manual,
        );
    }

    /** The owner renamed it in Garmin Connect. */
    public function correctClimbing(string $garminId, float $meters): void
    {
        $listed = $this->activities[$garminId];
        $this->activities[$garminId] = new GarminActivity(
            $listed->id,
            $listed->sport,
            $listed->startedAt,
            $listed->durationSeconds,
            $listed->distanceMeters,
            $meters,
            $listed->name,
            $listed->description,
            $listed->manual,
        );
    }

    public function rename(string $garminId, string $name): void
    {
        $listed = $this->activities[$garminId];
        $this->activities[$garminId] = new GarminActivity(
            $listed->id,
            $listed->sport,
            $listed->startedAt,
            $listed->durationSeconds,
            $listed->distanceMeters,
            $listed->elevationGainMeters,
            ActivityName::fromTrusted($name),
            $listed->description,
            $listed->manual,
        );
    }

    /** The owner wrote (or, with null, cleared) its description in Garmin Connect. */
    public function describe(string $garminId, ?string $description): void
    {
        $listed = $this->activities[$garminId];
        $this->activities[$garminId] = new GarminActivity(
            $listed->id,
            $listed->sport,
            $listed->startedAt,
            $listed->durationSeconds,
            $listed->distanceMeters,
            $listed->elevationGainMeters,
            $listed->name,
            $description === null ? null : Description::fromTrusted($description),
            $listed->manual,
        );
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
