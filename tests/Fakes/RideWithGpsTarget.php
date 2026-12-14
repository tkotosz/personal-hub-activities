<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Activity;
use App\Domain\LocateOutcome;
use App\Domain\LocateResult;
use App\Domain\PushOutcome;
use App\Domain\PushResult;
use App\Domain\TitleTarget;
use App\Domain\TitleTargetAccount;
use App\Infrastructure\RideWithGpsApi;

/** The ridewithgps title target as the tests set it up: what it answers, and the names it got. */
final class RideWithGpsTarget implements TitleTarget, TitleTargetAccount
{
    public PushOutcome $answer = PushOutcome::Pushed;
    /** @var array<string, string> activity id => the name pushed */
    public array $names = [];
    /** @var array<string, string> activity id => the target's id of its copy, as the target finds it */
    public array $copies = [];
    /** @var array<string, ?string> activity id => the id the hub gave with the push */
    public array $knownIds = [];
    public bool $connected = true;
    /** When set, every lookup fails (the target is down or over its rate limit). */
    public bool $failing = false;
    /** @var array<string, int> activity id => how many times its copy was looked up */
    public array $lookups = [];

    public function name(): string
    {
        return 'ridewithgps';
    }

    public function takes(Activity $activity): bool
    {
        // As RideWithGpsApi: Garmin uploads everything there but virtual rides.
        return $activity->sport->asString() !== RideWithGpsApi::NOT_UPLOADED_SPORT;
    }

    public function push(Activity $activity, ?string $knownId = null): PushResult
    {
        $this->knownIds[$activity->id->asString()] = $knownId;
        if ($this->answer !== PushOutcome::Pushed) {
            return new PushResult($this->answer);
        }
        $this->names[$activity->id->asString()] = $activity->name->asString();

        return new PushResult(
            PushOutcome::Pushed,
            $knownId
                ?? $this->copies[$activity->id->asString()]
                ?? 'ridewithgps-' . substr($activity->id->asString(), -6),
        );
    }

    public function locate(Activity $activity): LocateResult
    {
        $id = $activity->id->asString();
        $this->lookups[$id] = ($this->lookups[$id] ?? 0) + 1;
        if (!$this->connected) {
            return new LocateResult(LocateOutcome::NotConnected);
        }
        if ($this->failing) {
            return new LocateResult(LocateOutcome::Failed);
        }
        $copy = $this->copies[$id] ?? null;

        return $copy === null
            ? new LocateResult(LocateOutcome::NotFound)
            : new LocateResult(LocateOutcome::Found, $copy);
    }


    public function connected(): bool
    {
        return $this->connected;
    }
}
