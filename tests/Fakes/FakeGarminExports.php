<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\GarminActivity;
use App\Domain\GarminExport;
use App\Domain\GarminExports;
use App\Domain\UnreadableFile;

final class FakeGarminExports implements GarminExports
{
    /** @var array<string, array{list<GarminActivity>, list<string>}> */
    private array $exports = [];

    /**
     * @param list<GarminActivity> $activities
     * @param list<string> $fitFiles
     */
    public function has(string $path, array $activities, array $fitFiles): void
    {
        $this->exports[$path] = [$activities, $fitFiles];
    }

    public function open(string $path): GarminExport
    {
        [$activities, $fitFiles] = $this->exports[$path]
            ?? throw new UnreadableFile($path . ' is not a Garmin export.');

        return new class ($activities, $fitFiles) implements GarminExport {
            /**
             * @param list<GarminActivity> $activities
             * @param list<string> $fitFiles
             */
            public function __construct(private readonly array $activities, private readonly array $fitFiles)
            {
            }

            public function activities(): iterable
            {
                return $this->activities;
            }

            public function fitFiles(): iterable
            {
                return $this->fitFiles;
            }

            public function close(): void
            {
            }
        };
    }
}
