<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ImportGarminExport\Data\GarminImportReport;
use App\Application\ImportGarminExport\ImportGarminExport;
use App\Domain\GarminActivity;
use App\Tests\Fakes\FakeGarminExports;
use App\Tests\TestActivity;
use App\Tests\TestFit;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Psr\Clock\ClockInterface;
use Webmozart\Assert\Assert;

/** The ImportGarminExport use case (features/import_garmin_export.feature). */
final class ImportGarminExportContext implements Context
{
    /** @var array<string, array{list<GarminActivity>, list<string>}> */
    private array $exports = [];

    public function __construct(
        private readonly ImportGarminExport $import,
        private readonly FakeGarminExports $garminExports,
        private readonly LastResult $lastResult,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Given('the Garmin export :path lists activity :garminId :name started :start')]
    public function lists(string $path, string $garminId, string $name, string $start): void
    {
        $this->add($path, TestActivity::listed($garminId, Times::of($start)->format('c'), $name), null);
    }

    #[Given('the Garmin export :path lists the :sport activity :garminId :name started :start')]
    public function listsSport(string $path, string $sport, string $garminId, string $name, string $start): void
    {
        $this->add($path, TestActivity::listed($garminId, Times::of($start)->format('c'), $name, $sport), null);
    }

    #[Given('the Garmin export :path lists activity :garminId :name started :start with its file')]
    public function listsWithFile(string $path, string $garminId, string $name, string $start): void
    {
        $listed = TestActivity::listed($garminId, Times::of($start)->format('c'), $name);
        $this->add($path, $listed, self::file($start, 4));
    }

    #[Given('the Garmin export :path has a monitoring file created :time')]
    public function hasMonitoringFile(string $path, string $time): void
    {
        $this->add($path, null, self::file($time, 32));
    }

    #[Given('the Garmin export :path has an activity file created :time')]
    public function hasActivityFile(string $path, string $time): void
    {
        $this->add($path, null, self::file($time, 4));
    }

    #[Given('the owner imported the Garmin export :path')]
    #[When('the owner imports the Garmin export :path')]
    public function imports(string $path): void
    {
        $this->lastResult->value = $this->import->run($path, $this->clock->now());
    }

    #[Then('the Garmin import added :count activity without a file')]
    public function withoutFile(int $count): void
    {
        Assert::same($this->report()->withoutFile, $count);
    }

    #[Then('the Garmin import failed: :message')]
    public function failed(string $message): void
    {
        Assert::same($this->report()->error, $message);
    }

    private function add(string $path, ?GarminActivity $activity, ?string $file): void
    {
        [$activities, $files] = $this->exports[$path] ?? [[], []];
        if ($activity !== null) {
            $activities[] = $activity;
        }
        if ($file !== null) {
            $files[] = $file;
        }
        $this->exports[$path] = [$activities, $files];
        $this->garminExports->has($path, $activities, $files);
    }

    /** A FIT file of the given `file_id` type created at the given time. */
    private static function file(string $time, int $type): string
    {
        $created = Times::of($time)->format('c');

        $fit = TestFit::of(2, $created, 3600, 20000.0, 150, [['time' => $created]]);

        return TestFit::withFileId($fit, $created, $type);
    }

    private function report(): GarminImportReport
    {
        Assert::isInstanceOf($this->lastResult->value, GarminImportReport::class);

        return $this->lastResult->value;
    }
}
