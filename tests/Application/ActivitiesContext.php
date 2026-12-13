<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Activity;
use App\Domain\ActivityFiles;
use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryEvents;
use App\Tests\TestActivity;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The activities the hub keeps: setting them up, and checking them. Used by every feature. */
final class ActivitiesContext implements Context
{
    /** @var list<string> the files of the activities set up as from a Strava export */
    private array $exportFiles = [];

    public function __construct(
        private readonly InMemoryActivities $activities,
        private readonly InMemoryEvents $events,
        private readonly ActivityFiles $files,
    ) {
    }

    #[Given('the hub has activity :garminId :name started :start')]
    public function theHubHas(string $garminId, string $name, string $start): void
    {
        $this->activities->add(TestActivity::fromGarmin($garminId, Times::of($start)->format('c'), $name));
    }

    #[Given('the hub has the :sport activity :garminId :name started :start')]
    public function theHubHasSport(string $sport, string $garminId, string $name, string $start): void
    {
        $this->activities->add(
            TestActivity::fromGarmin($garminId, Times::of($start)->format('c'), $name, sport: $sport),
        );
    }

    /** An activity added earlier from a Strava export, its FIT file in the hub's files. */
    #[Given('the hub has the activity :name from a Strava export, started :start')]
    public function theHubHasFromExport(string $name, string $start): void
    {
        $activity = TestActivity::fromStravaExport(
            (string) (count($this->activities->all()) + 900),
            Times::of($start)->format('c'),
            $name,
        );
        $this->activities->add($activity);
        if ($activity->filePath !== null) {
            $this->files->write($activity->filePath, 'FIT');
            $this->exportFiles[] = $activity->filePath;
        }
    }

    #[Then('no activity from a Strava export is left, nor its file')]
    public function noneFromExport(): void
    {
        Assert::same($this->activities->fromStravaExport(), []);
        foreach ($this->exportFiles as $path) {
            Assert::false($this->files->exists($path), $path . ' is gone');
        }
    }

    #[Given('the hub has these activities:')]
    public function theHubHasThese(TableNode $table): void
    {
        foreach ($table->getColumnsHash() as $row) {
            $this->activities->add(TestActivity::fromGarmin(
                $row['garmin id'],
                Times::of($row['started'])->format('c'),
                'Activity ' . $row['garmin id'],
                sport: $row['sport'],
                meters: (float) $row['km'] * 1000,
                seconds: (int) $row['hours'] * 3600,
                climb: (float) $row['climb'],
            ));
        }
    }

    #[Then('the hub has :count activity')]
    #[Then('the hub has :count activities')]
    public function theHubHasCount(int $count): void
    {
        Assert::count($this->activities->all(), $count);
    }

    #[Then('activity :garminId is named :name')]
    public function isNamed(string $garminId, string $name): void
    {
        Assert::same($this->activity($garminId)->name->asString(), $name);
    }

    #[Then('activity :garminId\'s description is :description')]
    public function descriptionIs(string $garminId, string $description): void
    {
        Assert::same($this->activity($garminId)->description->asString(), $description);
    }

    #[Then('activity :garminId\'s original file is kept in the activities folder')]
    public function fileIsKept(string $garminId): void
    {
        $path = $this->activity($garminId)->filePath;
        Assert::notNull($path);
        Assert::startsWith($path, 'activities/');
        Assert::true($this->files->exists($path));
    }

    #[Then('activity :garminId has no file')]
    public function hasNoFile(string $garminId): void
    {
        Assert::null($this->activity($garminId)->filePath);
    }

    #[Then('the activity named :name came from the Strava export, with its file kept as plain FIT')]
    public function cameFromTheExport(string $name): void
    {
        $found = array_values(array_filter(
            $this->activities->all(),
            static fn (Activity $a): bool => $a->name->asString() === $name,
        ));
        Assert::count($found, 1);
        Assert::same($found[0]->source->value, 'strava-export');
        Assert::notNull($found[0]->filePath);
        Assert::true($this->files->exists($found[0]->filePath));
        $stored = $this->files->read($found[0]->filePath);
        Assert::false(str_starts_with($stored, "\x1f\x8b"), 'stored unpacked, not gzip');
    }

    #[Then('the activity named :name is known to Garmin as :garminId')]
    public function knownToGarmin(string $name, string $garminId): void
    {
        $found = array_values(array_filter(
            $this->activities->all(),
            static fn (Activity $a): bool => $a->name->asString() === $name,
        ));
        Assert::count($found, 1);
        Assert::same($found[0]->garminId?->asString(), $garminId);
    }

    #[Then('the hub announced :type')]
    public function announced(string $type): void
    {
        Assert::inArray($type, array_column($this->events->recorded, 'type'));
    }

    private function activity(string $garminId): Activity
    {
        return Find::activity($this->activities, $garminId);
    }
}
