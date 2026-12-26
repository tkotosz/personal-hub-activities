<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where a track went, to draw it on a map: lines with only the corners that matter. No line joins the
 * two sides of a pause in the recording (Pause).
 */
final readonly class Route
{
    /** No recorded place is farther from its line than this. */
    private const float TOLERANCE_METERS = 10.0;

    /** @param list<string> $lines each as EncodedLine writes it; none without positions */
    public function __construct(public array $lines)
    {
    }

    public static function of(Track $track): self
    {
        $lines = [];
        foreach (self::withoutPauses($track) as $line) {
            // a single place is no line
            if (count($line) > 1) {
                $lines[] = EncodedLine::of(SimplerLine::of($line, self::TOLERANCE_METERS));
            }
        }

        return new self($lines);
    }

    /** @return list<list<array{float, float}>> latitudes and longitudes, a new line after each pause */
    private static function withoutPauses(Track $track): array
    {
        $lines = [];
        $line = [];
        $previous = null;
        foreach ($track->points as $point) {
            if ($point->latitude === null || $point->longitude === null) {
                continue;
            }
            $here = Position::from($point->latitude, $point->longitude);
            if ($here instanceof InvalidValue) {
                continue;
            }
            if ($previous !== null && Pause::isBetween(...$previous, to: $here, toTime: $point->time)) {
                $lines[] = $line;
                $line = [];
            }
            $line[] = [$here->latitude, $here->longitude];
            $previous = [$here, $point->time];
        }
        if ($line !== []) {
            $lines[] = $line;
        }

        return $lines;
    }
}
