<?php

declare(strict_types=1);

namespace App\Application\ListSummits\ReadModel;

use App\Domain\Peak;

/** A peak of the map, and whether the owner reached it. */
final readonly class PeakView
{
    public function __construct(public Peak $peak, public bool $isReached)
    {
    }
}
