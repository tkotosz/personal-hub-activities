<?php

declare(strict_types=1);

namespace App\Tests;

use ZipArchive;

use function Safe\file_get_contents;
use function Safe\tempnam;
use function Safe\unlink;

final class TestZip
{
    private function __construct()
    {
    }

    /** @param array<string, string> $files name => contents */
    public static function of(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
