<?php

declare(strict_types=1);

namespace App\Application\ListSummits\ReadModel;

/** Reads the summits reached. */
interface SummitViews
{
    /** @return list<SummitView> every summit reached, the latest first visit first */
    public function all(): array;

    /** @return list<PeakView> the peaks the map has in a country, without passes, by id */
    public function peaksOf(string $country): array;

    /** @return list<SummitVisitView> what an activity reached, in that order */
    public function ofActivity(string $activityId): array;

    /** @return list<SummitVisitView> the visits to a summit, newest first */
    public function toSummit(string $summitId): array;

    /** @return list<PeakCountryView> by country code */
    public function countries(): array;

    /**
     * The checked activities with no known peak within about 50 km: probably in a country whose peaks
     * the hub does not have.
     *
     * @return list<string> their ids, newest first
     */
    public function withoutPeaksAround(): array;
}
