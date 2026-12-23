<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Finds the summits a track reached: the peaks and passes that the line through its recorded
 * points comes within REACHED_WITHIN_METERS of.
 *
 * No line is drawn between two points far apart (a gap in the recording): what was in between is
 * not known. Two entries of the map for one summit (close together, one's name in the other's)
 * count once, the closer one.
 */
final readonly class Summits
{
    public const float REACHED_WITHIN_METERS = 70.0;
    /**
     * Two points this far apart in both distance and time are a pause in the recording: the owner
     * may have gone any way between them, so no line joins them.
     */
    public const float PAUSE_METERS = 200.0;
    public const int PAUSE_SECONDS = 120;
    /** No line is longer than this, however quickly the next point came. */
    public const float LONGEST_LINE_METERS = 1000.0;
    /** Two entries this close to each other, with the same name, are one summit. */
    public const float SAME_SUMMIT_METERS = 400.0;
    /** How far outside a track's area a peak may be and still be reached, with room to spare. */
    public const float MARGIN_DEGREES = 0.01;
    /**
     * The map is cut into squares of this many degrees, and a line is compared with the peaks in
     * the squares around its end only: wide enough for LONGEST_LINE_METERS up to 60 degrees north or south.
     */
    private const float SQUARE_DEGREES = 0.02;

    /** @var array<string, list<Peak>> the peaks by the square they are in */
    private array $squares;

    /** @param list<Peak> $peaks the peaks and passes around the track */
    public function __construct(array $peaks)
    {
        $squares = [];
        foreach ($peaks as $peak) {
            [$row, $column] = self::square($peak->position);
            $squares[$row . ' ' . $column][] = $peak;
        }
        $this->squares = $squares;
    }

    /** @return list<SummitVisit> in the order they were reached */
    public function reachedBy(Track $track): array
    {
        /** @var array<string, SummitVisit> $closest */
        $closest = [];
        /** @var ?array{Position, DateTimeImmutable} $previous */
        $previous = null;
        foreach ($track->points as $point) {
            if ($point->latitude === null || $point->longitude === null) {
                continue;
            }
            $here = Position::from($point->latitude, $point->longitude);
            if ($here instanceof InvalidValue) {
                continue;
            }
            [$from, $fromTime] = $previous !== null && self::joined($previous, [$here, $point->time])
                ? $previous
                : [$here, $point->time];
            foreach ($this->around($here) as $peak) {
                [$meters, $share] = $peak->position->closestOnLine($from, $here);
                $best = $closest[$peak->id] ?? null;
                if ($meters <= self::REACHED_WITHIN_METERS && ($best === null || $meters < $best->distanceMeters)) {
                    $closest[$peak->id] = new SummitVisit(
                        $peak,
                        self::between($fromTime, $point->time, $share),
                        $meters,
                    );
                }
            }
            $previous = [$here, $point->time];
        }

        return self::inOrder(self::withoutDoubles(array_values($closest)));
    }

    /**
     * @param array{Position, DateTimeImmutable} $from
     * @param array{Position, DateTimeImmutable} $to
     */
    private static function joined(array $from, array $to): bool
    {
        $meters = $from[0]->metersTo($to[0]);
        $seconds = $to[1]->getTimestamp() - $from[1]->getTimestamp();

        return $meters <= self::PAUSE_METERS
            || ($meters <= self::LONGEST_LINE_METERS && $seconds <= self::PAUSE_SECONDS);
    }

    /** @return iterable<Peak> */
    private function around(Position $position): iterable
    {
        [$row, $column] = self::square($position);
        for ($r = $row - 1; $r <= $row + 1; $r++) {
            for ($c = $column - 1; $c <= $column + 1; $c++) {
                yield from $this->squares[$r . ' ' . $c] ?? [];
            }
        }
    }

    /** @return array{int, int} */
    private static function square(Position $position): array
    {
        return [
            (int) floor($position->latitude / self::SQUARE_DEGREES),
            (int) floor($position->longitude / self::SQUARE_DEGREES),
        ];
    }

    private static function between(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        float $share,
    ): DateTimeImmutable {
        $seconds = (int) round(($to->getTimestamp() - $from->getTimestamp()) * $share);

        return $from->setTimestamp($from->getTimestamp() + $seconds);
    }

    /**
     * @param list<SummitVisit> $visits
     * @return list<SummitVisit> the closest visit of each summit
     */
    private static function withoutDoubles(array $visits): array
    {
        usort($visits, static fn (SummitVisit $a, SummitVisit $b): int => $a->distanceMeters <=> $b->distanceMeters);
        $kept = [];
        foreach ($visits as $visit) {
            foreach ($kept as $other) {
                if (
                    $visit->peak->sharesNameWith($other->peak)
                    && $visit->peak->position->metersTo($other->peak->position) <= self::SAME_SUMMIT_METERS
                ) {
                    continue 2;
                }
            }
            $kept[] = $visit;
        }

        return $kept;
    }

    /**
     * @param list<SummitVisit> $visits
     * @return list<SummitVisit>
     */
    private static function inOrder(array $visits): array
    {
        usort($visits, static fn (SummitVisit $a, SummitVisit $b): int => $a->reachedAt <=> $b->reachedAt);

        return $visits;
    }
}
