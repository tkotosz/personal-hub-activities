<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ForgetExportPushes\Data\ForgetReport;
use App\Application\ForgetExportPushes\ForgetExportPushes;
use App\Application\ImportStravaExport\Data\ImportReport;
use App\Application\ImportStravaExport\ImportStravaExport;
use App\Domain\ActivityName;
use App\Domain\Description;
use App\Domain\StravaExportRow;
use App\Tests\Fakes\FakeStravaExports;
use App\Tests\TestFit;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use InvalidArgumentException;
use Webmozart\Assert\Assert;

use function Safe\gzencode;

/** The ImportStravaExport use case (features/import_strava_export.feature). */
final class ImportStravaExportContext implements Context
{
    /** @var array<string, array{list<StravaExportRow>, array<string, string>}> */
    private array $exports = [];

    public function __construct(
        private readonly ImportStravaExport $import,
        private readonly ForgetExportPushes $forget,
        private readonly FakeStravaExports $stravaExports,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the Strava export :path has :name started :start')]
    public function exportHas(string $path, string $name, string $start): void
    {
        $this->add($path, $name, $start, null);
    }

    #[Given('the Strava export :path has :name started :start with the FIT file :file')]
    public function exportHasWithFile(string $path, string $name, string $start, string $file): void
    {
        $startedAt = Times::of($start)->format('c');
        $this->add(
            $path,
            $name,
            $start,
            $file,
            gzencode(TestFit::of(2, $startedAt, 7200, 52000.0, 640, [['time' => $startedAt]])),
        );
    }

    /** Strava's "Activity Date" can be minutes off the recording's start; the FIT file says the truth. */
    #[Given('the Strava export :path has the :sport :name dated :date whose FIT file :file started :start')]
    public function exportHasOffDate(
        string $path,
        string $sport,
        string $name,
        string $date,
        string $file,
        string $start,
    ): void {
        $startedAt = Times::of($start)->format('c');
        $fitSport = ['cycling' => 2, 'alpine skiing' => 13][$sport] ?? throw new InvalidArgumentException($sport);
        $this->add(
            $path,
            $name,
            $date,
            $file,
            gzencode(TestFit::of($fitSport, $startedAt, 7200, 52000.0, 640, [['time' => $startedAt]])),
        );
    }

    #[Given('the owner imported the Strava export :path')]
    #[When('the owner imports the Strava export :path')]
    public function imports(string $path): void
    {
        $this->lastResult->value = $this->import->run($path);
    }

    #[When('the Strava pushes for the names in :path are dropped')]
    public function forget(string $path): void
    {
        $this->lastResult->value = $this->forget->run($path);
    }

    #[Then(':count Strava push was dropped')]
    #[Then(':count Strava pushes were dropped')]
    public function forgotten(int $count): void
    {
        Assert::isInstanceOf($this->lastResult->value, ForgetReport::class);
        Assert::same($this->lastResult->value->forgotten, $count);
    }

    #[Then('the import named :count activity')]
    public function named(int $count): void
    {
        Assert::same($this->report()->named, $count);
    }

    #[Then('the import skipped :count line')]
    public function skipped(int $count): void
    {
        Assert::same($this->report()->skipped, $count);
    }

    #[Then('the import failed: :message')]
    public function failed(string $message): void
    {
        Assert::same($this->report()->error, $message);
    }

    private function add(string $path, string $name, string $start, ?string $file, string $contents = ''): void
    {
        [$rows, $files] = $this->exports[$path] ?? [[], []];
        $rows[] = new StravaExportRow(
            (string) (count($rows) + 1),
            Times::of($start),
            ActivityName::fromTrusted($name),
            Description::empty(),
            'Ride',
            $file,
        );
        if ($file !== null) {
            $files[$file] = $contents;
        }
        $this->exports[$path] = [$rows, $files];
        $this->stravaExports->has($path, $rows, $files);
    }

    private function report(): ImportReport
    {
        Assert::isInstanceOf($this->lastResult->value, ImportReport::class);

        return $this->lastResult->value;
    }
}
