<?php

declare(strict_types=1);

namespace App\Application\ListTowns\ReadModel;

/** Reads the towns the owner was in. */
interface TownViews
{
    /** @return list<TownView> the collected ones, the latest first visit first */
    public function all(): array;

    /** @return list<TownView> those no activity reached, only their border was crossed; in the same order */
    public function passed(): array;

    /** Null: no activity went inside its border. */
    public function one(string $townId): ?TownView;

    /** @return list<TownVisitView> what an activity reached, in that order */
    public function ofActivity(string $activityId): array;

    /** @return list<TownVisitView> those a TownView counts, newest first */
    public function toTown(string $townId): array;

    /** @return list<TownCountryView> by country code */
    public function countries(): array;
}
