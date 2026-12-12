<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\StravaExport;
use App\Domain\StravaExportRow;
use App\Domain\StravaExports;
use App\Domain\UnreadableFile;

final class FakeStravaExports implements StravaExports
{
    /** @var array<string, array{list<StravaExportRow>, array<string, string>}> */
    private array $exports = [];

    /**
     * @param list<StravaExportRow> $rows
     * @param array<string, string> $files
     */
    public function has(string $path, array $rows, array $files = []): void
    {
        $this->exports[$path] = [$rows, $files];
    }

    public function open(string $path): StravaExport
    {
        [$rows, $files] = $this->exports[$path] ?? throw new UnreadableFile($path . ' is not a Strava export.');

        return new class ($rows, $files) implements StravaExport {
            /**
             * @param list<StravaExportRow> $rows
             * @param array<string, string> $files
             */
            public function __construct(private readonly array $rows, private readonly array $files)
            {
            }

            public function rows(): iterable
            {
                return $this->rows;
            }

            public function file(string $name): ?string
            {
                return $this->files[$name] ?? null;
            }

            public function close(): void
            {
            }
        };
    }
}
