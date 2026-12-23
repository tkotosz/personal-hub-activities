<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Position;

/** Valid peaks for tests, with an id made from the name (invented names only). */
final class TestPeak
{
    private function __construct()
    {
    }

    public static function of(
        string $name,
        float $latitude,
        float $longitude,
        ?int $elevation = null,
        ?string $id = null,
        PeakKind $kind = PeakKind::Peak,
    ): Peak {
        return Peak::fromTrusted(
            $id ?? 'node/' . crc32($name),
            $kind,
            $name,
            $elevation,
            Position::fromTrusted($latitude, $longitude),
        );
    }
}
