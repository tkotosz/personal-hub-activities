<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * One opened Garmin account export: its activity list (the `*_summarizedActivities.json` files)
 * and the activity FIT files it holds. The list does not say which file belongs to which
 * activity; they are matched by start time.
 */
interface GarminExport
{
    /** @return iterable<GarminActivity> */
    public function activities(): iterable;

    /**
     * Every FIT file of the export (activities, but also monitoring, settings and the like: the
     * reader tells them apart).
     *
     * @return iterable<string>
     */
    public function fitFiles(): iterable;

    public function close(): void;
}
