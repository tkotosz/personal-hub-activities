<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Finds the summits a track reached: the peaks and passes that the line through its recorded
 * points comes within REACHED_WITHIN_METERS of; or within LEVEL_WITHIN_METERS, when the height
 * recorded there is the summit's (within LEVEL_METERS). The map's point is often a tower or a stone
 * a few steps from where the way ends, while a road passing below a top is much lower.
 *
 * No line is drawn over a pause in the recording (Pause): what was in between is not known. Two
 * entries of the map for one summit (close together, one's name in the other's) count once, the
 * closer one.
 */
final readonly class Summits
{
    public const float REACHED_WITHIN_METERS = 70.0;
    public const float LEVEL_WITHIN_METERS = 100.0;
    /** Meters up or down: a recorded height is off by a few. */
    public const float LEVEL_METERS = 10.0;
    /** How far outside a track's area a peak may be and still be reached, with room to spare. */
    public const float MARGIN_DEGREES = 0.01;
    /**
     * The map is cut into squares of this many degrees, and a line is compared with the peaks in
     * the squares around its end only: wide enough for Pause::LONGEST_LINE_METERS up to 60 degrees
     * north or south.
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
        /** @var ?array{Position, DateTimeImmutable, ?float} $previous the place, the time, the height */
        $previous = null;
        foreach ($track->points as $point) {
            if ($point->latitude === null || $point->longitude === null) {
                continue;
            }
            $here = Position::from($point->latitude, $point->longitude);
            if ($here instanceof InvalidValue) {
                continue;
            }
            $now = [$here, $point->time, $point->elevationMeters];
            [$from, $fromTime, $fromHeight] = $previous !== null
                && !Pause::isBetween($previous[0], $previous[1], $here, $point->time) ? $previous : $now;
            foreach ($this->around($here) as $peak) {
                [$meters, $share] = $peak->position->closestOnLine($from, $here);
                $best = $closest[$peak->id] ?? null;
                if (
                    ($best === null || $meters < $best->distanceMeters)
                    && self::isReached($peak, $meters, self::heightAt($share, $fromHeight, $point->elevationMeters))
                ) {
                    $closest[$peak->id] = new SummitVisit(
                        $peak,
                        self::between($fromTime, $point->time, $share),
                        $meters,
                    );
                }
            }
            $previous = $now;
        }

        return self::inOrder(self::withoutDoubles(array_values($closest)));
    }

    private static function isReached(Peak $peak, float $meters, ?float $height): bool
    {
        return $meters <= self::REACHED_WITHIN_METERS || (
            $meters <= self::LEVEL_WITHIN_METERS
            && $height !== null
            && $peak->elevationMeters !== null
            && abs($height - $peak->elevationMeters) <= self::LEVEL_METERS
        );
    }

    /** The height on the way from one point to the next; null when one of them has none. */
    private static function heightAt(float $share, ?float $from, ?float $to): ?float
    {
        return $from === null || $to === null ? null : $from + ($to - $from) * $share;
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
                if ($visit->peak->isSameSummitAs($other->peak)) {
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
