<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Activity;
use App\Domain\PushOutcome;
use App\Domain\TitleTarget;
use App\Domain\TitleTargetAccount;

/** The ridewithgps title target as the tests set it up: what it answers, and the names it got. */
final class RideWithGpsTarget implements TitleTarget, TitleTargetAccount
{
    public PushOutcome $answer = PushOutcome::Pushed;
    /** @var array<string, string> activity id => the name pushed */
    public array $names = [];
    public bool $connected = true;
    /** @var list<string> the codes it was connected with */
    public array $codes = [];

    public function name(): string
    {
        return 'ridewithgps';
    }

    public function push(Activity $activity): PushOutcome
    {
        if ($this->answer === PushOutcome::Pushed) {
            $this->names[$activity->id->asString()] = $activity->name->asString();
        }

        return $this->answer;
    }

    public function configured(): bool
    {
        return true;
    }

    public function connected(): bool
    {
        return $this->connected;
    }

    public function authorizeUrl(string $redirectUri, string $state): string
    {
        $query = http_build_query(['redirect_uri' => $redirectUri, 'state' => $state]);

        return 'https://' . $this->name() . '.test/authorize?' . $query;
    }

    public function connect(string $code, string $redirectUri): ?string
    {
        if ($code === 'refused') {
            return 'The target refused the code.';
        }
        $this->codes[] = $code;
        $this->connected = true;

        return null;
    }

    public function disconnect(): void
    {
        $this->connected = false;
    }
}
