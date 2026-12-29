<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Activity;
use App\Domain\LocateOutcome;
use App\Domain\LocateResult;
use App\Domain\PushOutcome;
use App\Domain\PushResult;
use App\Domain\SearchedCopies;
use App\Domain\TitleTargetAccount;
use Closure;

/** The strava title target as the tests set it up: what it answers, and the names it got. */
final class StravaTarget implements SearchedCopies, TitleTargetAccount
{
    public PushOutcome $answer = PushOutcome::Pushed;
    /** What happens elsewhere while the next push is under way, once. */
    public ?Closure $meanwhile = null;
    /** @var array<string, string> activity id => the name pushed */
    public array $names = [];
    /** @var array<string, string> activity id => the description pushed; none when it was left alone */
    public array $descriptions = [];
    /** @var array<string, int> activity id => how many times it was pushed */
    public array $pushes = [];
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
        return 'strava';
    }

    public function takes(Activity $activity): bool
    {
        return true;
    }

    public function push(Activity $activity, ?string $description, ?string $knownId = null): PushResult
    {
        $this->knownIds[$activity->id->asString()] = $knownId;
        if ($this->answer !== PushOutcome::Pushed) {
            return new PushResult($this->answer);
        }
        $this->pushes[$activity->id->asString()] = ($this->pushes[$activity->id->asString()] ?? 0) + 1;
        $this->names[$activity->id->asString()] = $activity->name->asString();
        if ($description !== null) {
            $this->descriptions[$activity->id->asString()] = $description;
        }

        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;
        if ($meanwhile !== null) {
            $meanwhile();
        }

        return new PushResult(
            PushOutcome::Pushed,
            $knownId
                ?? $this->copies[$activity->id->asString()]
                ?? 'strava-' . substr($activity->id->asString(), -6),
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
