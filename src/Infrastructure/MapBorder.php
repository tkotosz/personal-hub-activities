<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Position;

/** A named border on the map, and the middle of what it surrounds where the map names one. */
final readonly class MapBorder
{
    public function __construct(
        /** The map's own id of it, e.g. `relation/123`. */
        public string $id,
        public string $name,
        public BorderLines $lines,
        /** Its place of the role `admin_centre`, else `label`. */
        public ?Position $center,
    ) {
    }
}
