<?php

declare(strict_types=1);

namespace App\Domain;

/** The summits and towns one activity reached. */
final readonly class PlacesReached
{
    /**
     * @param list<ReachedSummit> $summits in the order it reached them
     * @param list<ReachedTown> $towns in the order it went into them
     */
    public function __construct(public array $summits, public array $towns)
    {
    }
}
