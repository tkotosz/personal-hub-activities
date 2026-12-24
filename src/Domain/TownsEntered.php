<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Finds the towns whose official border a track went inside, fields and forests included, and which of
 * them it reached: those it came within NEAR_METERS of the center of, inside the border. A border alone
 * says little: a town can own land and villages many kilometers away. In a town without a known center
 * the border is enough. The line between two recorded points is looked at every few meters, except over a
 * pause in the recording (Pause).
 *
 * The towns of a country lie side by side, so a place is in one of them at most.
 */
final readonly class TownsEntered
{
    /** How close to a town's center one has been there. */
    public const float NEAR_METERS = 1000.0;
    /** The line between two points is looked at this often at least. */
    private const float STEP_METERS = 25.0;

    /** @var list<array{Town, Area}> each town with the area around it */
    private array $towns;

    /** @param list<Town> $towns the towns around the track */
    public function __construct(array $towns)
    {
        $this->towns = array_map(static fn (Town $t): array => [$t, $t->outline->area()], $towns);
    }

    /** @return list<TownVisit> in the order they were entered */
    public function enteredBy(Track $track): array
    {
        /** @var array<string, TownVisit> $visits */
        $visits = [];
        $current = null;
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
            [$from, $fromTime] = $previous !== null && !Pause::isBetween(...$previous, to: $here, toTime: $point->time)
                ? $previous
                : [$here, $point->time];
            foreach (self::steps($from, $fromTime, $here, $point->time) as [$position, $time]) {
                $town = $current !== null && $current->outline->holds($position) ? $current : $this->at($position);
                if ($town !== null && $town !== $current) {
                    $visits[$town->id] ??= new TownVisit($town->id, $town->name, $time, null);
                }
                if ($town !== null && $visits[$town->id]->reachedAt === null && self::isNear($town, $position)) {
                    $visits[$town->id] = $visits[$town->id]->reached($time);
                }
                $current = $town;
            }
            $previous = [$here, $point->time];
        }

        return array_values($visits);
    }

    private static function isNear(Town $town, Position $position): bool
    {
        return $town->center === null || $town->center->metersTo($position) <= self::NEAR_METERS;
    }

    private function at(Position $position): ?Town
    {
        foreach ($this->towns as [$town, $area]) {
            if ($area->holds($position) && $town->outline->holds($position)) {
                return $town;
            }
        }

        return null;
    }

    /**
     * The places on the way from one point to the next, without the first and with the last.
     *
     * @return iterable<array{Position, DateTimeImmutable}>
     */
    private static function steps(
        Position $from,
        DateTimeImmutable $fromTime,
        Position $to,
        DateTimeImmutable $toTime,
    ): iterable {
        $count = max(1, (int) ceil($from->metersTo($to) / self::STEP_METERS));
        $seconds = $toTime->getTimestamp() - $fromTime->getTimestamp();
        for ($i = 1; $i < $count; $i++) {
            $share = $i / $count;
            yield [
                Position::fromTrusted(
                    $from->latitude + ($to->latitude - $from->latitude) * $share,
                    $from->longitude + ($to->longitude - $from->longitude) * $share,
                ),
                $fromTime->setTimestamp($fromTime->getTimestamp() + (int) round($seconds * $share)),
            ];
        }
        yield [$to, $toTime];
    }
}
