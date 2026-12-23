<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Activity;
use App\Domain\CopyListing;
use App\Domain\ListedCopies;
use App\Domain\ListedCopy;
use App\Domain\PushOutcome;
use App\Domain\PushResult;
use App\Domain\TitleTargetAccount;
use App\Infrastructure\RideWithGpsApi;
use DateTimeImmutable;

/**
 * The ridewithgps title target as the tests set it up: its trips, what it answers, and the names it
 * got. Like RideWithGpsApi, it renames a trip by its id only, and lists every trip.
 */
final class RideWithGpsTarget implements ListedCopies, TitleTargetAccount
{
    public PushOutcome $answer = PushOutcome::Pushed;
    /** @var array<string, string> activity id => the name pushed */
    public array $names = [];
    /** @var array<string, string> activity id => the description pushed; none when it was left alone */
    public array $descriptions = [];
    /** @var array<int|string, DateTimeImmutable> trip id ("77" becomes an int key) => when it departed */
    public array $trips = [];
    /** @var array<string, ?string> activity id => the id the hub gave with the push */
    public array $knownIds = [];
    public bool $connected = true;
    /** When set, the trip list cannot be read whole (down, or a page failed). */
    public bool $failing = false;
    /** How many times the trip list was read. */
    public int $listings = 0;

    public function name(): string
    {
        return 'ridewithgps';
    }

    public function takes(Activity $activity): bool
    {
        // As RideWithGpsApi: Garmin uploads everything there but virtual rides.
        return $activity->sport->asString() !== RideWithGpsApi::NOT_UPLOADED_SPORT;
    }

    public function push(Activity $activity, ?string $description, ?string $knownId = null): PushResult
    {
        $this->knownIds[$activity->id->asString()] = $knownId;
        if ($knownId === null) {
            return new PushResult(PushOutcome::NotThereYet);
        }
        if ($this->answer !== PushOutcome::Pushed) {
            return new PushResult($this->answer);
        }
        if (!isset($this->trips[$knownId])) {
            return new PushResult(PushOutcome::Gone);
        }
        $this->names[$activity->id->asString()] = $activity->name->asString();
        if ($description !== null) {
            $this->descriptions[$activity->id->asString()] = $description;
        }

        return new PushResult(PushOutcome::Pushed, $knownId);
    }

    public function copies(): CopyListing
    {
        $this->listings++;
        if (!$this->connected) {
            return CopyListing::notConnected();
        }
        if ($this->failing) {
            return CopyListing::failed();
        }
        $copies = [];
        foreach ($this->trips as $id => $departedAt) {
            $copies[] = new ListedCopy((string) $id, $departedAt);
        }

        return CopyListing::complete($copies);
    }

    public function connected(): bool
    {
        return $this->connected;
    }
}
