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
use App\Tests\TestGpx;
use App\Tests\TestTcx;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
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

    #[Given('the Strava export :path has :name started :start described as:')]
    public function exportHasDescribed(string $path, string $name, string $start, PyStringNode $description): void
    {
        $this->add($path, $name, $start, null, description: $description->getRaw());
    }

    #[Given('the Strava export :path has :name started :start with the FIT file :file')]
    public function exportHasWithFile(string $path, string $name, string $start, string $file): void
    {
        $this->exportHasTypeWithFile($path, 'Ride', $name, $start, $file);
    }

    #[Given('the Strava export :path has :name started :start with the FIT file :file, which says it was virtual')]
    public function exportHasWithVirtualFile(string $path, string $name, string $start, string $file): void
    {
        $this->exportHasTypeWithFile($path, 'Ride', $name, $start, $file, 58);
    }

    /** The file says cycling, whatever Strava calls it. */
    #[Given('the Strava export :path has the :type :name started :start with the FIT file :file')]
    public function exportHasTypeWithFile(
        string $path,
        string $type,
        string $name,
        string $start,
        string $file,
        ?int $subSport = null,
    ): void {
        $startedAt = Times::of($start)->format('c');
        $this->add(
            $path,
            $name,
            $start,
            $file,
            gzencode(TestFit::of(2, $startedAt, 7200, 52000.0, 640, [['time' => $startedAt]], subSport: $subSport)),
            $type,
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

    /**
     * Lines with a GPX or TCX file (by the file's extension; `.gz` compressed): the file has the
     * given number of points, a second apart from the start, and nothing else.
     */
    #[Given('the Strava export :path has these lines:')]
    public function exportHasLines(string $path, TableNode $lines): void
    {
        foreach ($lines->getColumnsHash() as $line) {
            $started = Times::of($line['started']);
            $start = $started->format('Y-m-d\TH:i:s\Z');
            $times = [];
            for ($i = 0; $i < (int) $line['points']; $i++) {
                $times[] = $started->modify("+{$i} seconds")->format('Y-m-d\TH:i:s\Z');
            }
            $file = $line['file'];
            $contents = str_contains($file, '.tcx')
                ? TestTcx::of($start, array_map(static fn (string $t): array => ['time' => $t], $times))
                : TestGpx::of(
                    array_map(static fn (string $t): array => ['time' => $t, 'lat' => 46.4, 'lon' => 20.3], $times),
                    $start,
                );
            $this->add(
                $path,
                $line['name'],
                $line['started'],
                $file,
                str_ends_with($file, '.gz') ? gzencode($contents) : $contents,
                $line['type'],
                [(int) $line['elapsed seconds'], (float) $line['distance meters'], (float) $line['climbing meters']],
            );
        }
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

    /** @param array{int, float, float}|null $numbers elapsed seconds, distance and climbing in meters */
    private function add(
        string $path,
        string $name,
        string $start,
        ?string $file,
        string $contents = '',
        string $type = 'Ride',
        ?array $numbers = null,
        string $description = '',
    ): void {
        [$rows, $files] = $this->exports[$path] ?? [[], []];
        $rows[] = new StravaExportRow(
            (string) (count($rows) + 1),
            Times::of($start),
            ActivityName::fromTrusted($name),
            Description::fromTrusted($description),
            $type,
            $file,
            $numbers[0] ?? null,
            $numbers[1] ?? null,
            $numbers[2] ?? null,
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
