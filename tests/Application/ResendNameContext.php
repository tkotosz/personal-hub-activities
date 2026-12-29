<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RenameActivity\Error\ActivityNotFound;
use App\Application\ResendName\ResendName;
use App\Infrastructure\InMemoryActivities;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The ResendName use case (features/resend_name.feature). */
final class ResendNameContext implements Context
{
    public function __construct(
        private readonly ResendName $resend,
        private readonly InMemoryActivities $activities,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner has the name of activity :garminId sent again')]
    public function sendsAgain(string $garminId): void
    {
        $id = Find::activity($this->activities, $garminId)->id->asString();
        $this->lastResult->value = $this->resend->run($id);
    }

    #[When('the owner has the name of an unknown activity sent again')]
    public function sendsUnknownAgain(): void
    {
        $this->lastResult->value = $this->resend->run('01a26975-4fbd-754c-92e2-b9c344f9c8bd');
    }

    #[Then('it is refused: there is no such activity')]
    public function refusedAsMissing(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ActivityNotFound::class);
    }
}
