<?php

declare(strict_types=1);

namespace App\Application\ListSummits;

use App\Application\ListSummits\ReadModel\PeakCountryView;
use App\Application\ListSummits\ReadModel\PeakView;
use App\Application\ListSummits\ReadModel\SummitView;
use App\Application\ListSummits\ReadModel\SummitViews;
use App\Application\ListSummits\ReadModel\SummitVisitView;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Position;

/** Shows the summits the owner reached, and what the hub knows of the map's peaks. */
final readonly class ListSummits
{
    public function __construct(private SummitViews $views)
    {
    }

    /** @return list<SummitView> */
    public function all(): array
    {
        return $this->views->all();
    }

    /**
     * A country's peaks, reached and still to reach. The map has some summits twice, and a visit
     * counts for one of the two: the other is left out, or it could never be reached.
     *
     * @return list<PeakView>
     */
    public function peaksOf(string $country): array
    {
        $reached = array_map(static fn (SummitView $s): Peak => Peak::fromTrusted(
            $s->id,
            PeakKind::from($s->kind),
            $s->name,
            $s->elevationMeters,
            Position::fromTrusted($s->latitude, $s->longitude),
        ), $this->views->all());

        return array_values(array_filter(
            $this->views->peaksOf($country),
            static fn (PeakView $view): bool => $view->isReached
                || !array_any($reached, static fn (Peak $p): bool => $p->isSameSummitAs($view->peak)),
        ));
    }

    /** @return list<SummitVisitView> */
    public function ofActivity(string $activityId): array
    {
        return $this->views->ofActivity($activityId);
    }

    /** @return list<SummitVisitView> */
    public function toSummit(string $summitId): array
    {
        return $this->views->toSummit($summitId);
    }

    /** @return list<PeakCountryView> */
    public function countries(): array
    {
        return $this->views->countries();
    }

    /** @return list<string> */
    public function withoutPeaksAround(): array
    {
        return $this->views->withoutPeaksAround();
    }
}
