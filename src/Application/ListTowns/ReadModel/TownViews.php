<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

/** Reads the towns the owner was in. */
interface TownViews
{
    /** @return list<TownView> every one, the latest first visit first */
    public function all(): array;

    /** Null: no activity went through it. */
    public function one(string $townId): ?TownView;

    /** @return list<TownVisitView> what an activity went through, in that order */
    public function ofActivity(string $activityId): array;

    /** @return list<TownVisitView> the visits to a town, newest first */
    public function toTown(string $townId): array;

    /** @return list<TownCountryView> by country code */
    public function countries(): array;
}
