<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RenameActivity\Data\RenameCommand;
use App\Application\RenameActivity\Error\ActivityNotFound;
use App\Application\RenameActivity\RenameActivity;
use App\Domain\Activity;
use App\Domain\InvalidValue;
use App\Infrastructure\InMemoryActivities;
use App\Tests\Fakes\StravaTarget;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The RenameActivity use case (features/rename_activity.feature). */
final class RenameActivityContext implements Context
{
    public function __construct(
        private readonly RenameActivity $rename,
        private readonly InMemoryActivities $activities,
        private readonly LastResult $lastResult,
        private readonly StravaTarget $strava,
    ) {
    }

    #[Given('the owner renamed activity :garminId in the hub to :name')]
    #[When('the owner renames activity :garminId to :name')]
    public function renames(string $garminId, string $name): void
    {
        $this->run($garminId, $name, null);
    }

    #[Given('the owner renamed activity :garminId in the hub to :name with the description :description')]
    #[When('the owner renames activity :garminId to :name with the description :description')]
    public function renamesWithDescription(string $garminId, string $name, string $description): void
    {
        $this->run($garminId, $name, $description);
    }

    #[Given('the owner renames activity :garminId in the hub to :name while Strava takes the name')]
    public function renamesDuringThePush(string $garminId, string $name): void
    {
        $this->strava->meanwhile = fn () => $this->run($garminId, $name, null);
    }

    #[Given('the owner renamed the activity named :old in the hub to :name')]
    public function renamesByName(string $old, string $name): void
    {
        $found = array_values(array_filter(
            $this->activities->all(),
            static fn (Activity $a): bool => $a->name->asString() === $old,
        ));
        Assert::count($found, 1);
        $this->lastResult->value = $this->rename->run(new RenameCommand($found[0]->id->asString(), $name, null));
    }

    #[Then('the rename is refused: :message')]
    public function refused(string $message): void
    {
        $refused = $this->lastResult->value;
        Assert::isList($refused);
        Assert::allIsInstanceOf($refused, InvalidValue::class);
        Assert::same(array_map(static fn (InvalidValue $e): string => $e->message, $refused), [$message]);
    }

    #[Then('the rename is refused: there is no such activity')]
    public function refusedAsMissing(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ActivityNotFound::class);
    }

    private function run(string $garminId, string $name, ?string $description): void
    {
        // 999 is the features' activity that does not exist: an id no activity has
        $id = $garminId === '999'
            ? '01a26975-4fbd-754c-92e2-b9c344f9c8bd'
            : Find::activity($this->activities, $garminId)->id->asString();
        $this->lastResult->value = $this->rename->run(new RenameCommand($id, $name, $description));
    }
}
