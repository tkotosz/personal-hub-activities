<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** A place on the map, in degrees. */
final readonly class Position
{
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;

    private function __construct(public float $latitude, public float $longitude)
    {
    }

    public static function from(float $latitude, float $longitude): self|InvalidValue
    {
        return abs($latitude) <= 90.0 && abs($longitude) <= 180.0
            ? new self($latitude, $longitude)
            : new InvalidValue('position', 'INVALID_POSITION', 'Not a place on the map.');
    }

    public static function fromTrusted(float $latitude, float $longitude): self
    {
        $position = self::from($latitude, $longitude);
        if ($position instanceof InvalidValue) {
            throw new RuntimeException(sprintf('Position %f, %f is not valid.', $latitude, $longitude));
        }

        return $position;
    }

    public function metersTo(self $other): float
    {
        [$x, $y] = $this->offsetTo($other);

        return hypot($x, $y);
    }

    /**
     * How close the straight line between two places comes to this one, and where on the line that
     * is (0 at its start, 1 at its end). On a flat map around this place: exact enough for lines of
     * a few hundred meters.
     *
     * @return array{float, float} meters, share of the line
     */
    public function closestOnLine(self $from, self $to): array
    {
        [$ax, $ay] = $this->offsetTo($from);
        [$bx, $by] = $this->offsetTo($to);
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $squared = $dx * $dx + $dy * $dy;
        $share = $squared > 0.0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $squared)) : 0.0;

        return [hypot($ax + $share * $dx, $ay + $share * $dy), $share];
    }

    /** @return array{float, float} meters east and north of this place */
    private function offsetTo(self $other): array
    {
        return [
            ($other->longitude - $this->longitude) * self::METERS_PER_DEGREE * cos(deg2rad($this->latitude)),
            ($other->latitude - $this->latitude) * self::METERS_PER_DEGREE,
        ];
    }
}
