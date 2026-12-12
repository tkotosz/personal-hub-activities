<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Activity;
use App\Domain\PushOutcome;
use App\Domain\TitleTarget;

/** The ridewithgps title target as the tests set it up: what it answers, and the names it got. */
final class RideWithGpsTarget implements TitleTarget
{
    public PushOutcome $answer = PushOutcome::Pushed;
    /** @var array<string, string> activity id => the name pushed */
    public array $names = [];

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
}
