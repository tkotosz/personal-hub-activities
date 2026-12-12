<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's Garmin Connect account, read through the Personal API key. */
interface Garmin
{
    /**
     * The activities, newest first, lazily (a page at a time): the caller stops when it has seen
     * enough.
     *
     * @return iterable<GarminActivity>
     * @throws GarminUnavailable
     */
    public function activities(): iterable;

    /**
     * The activity's original file (FIT), as recorded.
     *
     * @throws GarminUnavailable
     */
    public function originalFile(GarminActivityId $id): string;
}
