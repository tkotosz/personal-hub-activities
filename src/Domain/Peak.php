<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** A named peak or pass of the map (OpenStreetMap). */
final readonly class Peak
{
    public const int MAX_NAME_LENGTH = 200;
    /** Two entries this close to each other, with the same name, are one summit. */
    private const float SAME_SUMMIT_METERS = 400.0;

    private function __construct(
        /** The map's own id of it, e.g. `node/123`. */
        public string $id,
        public PeakKind $kind,
        public string $name,
        /** Meters above sea level; null when the map does not say. */
        public ?int $elevationMeters,
        public Position $position,
    ) {
    }

    public static function from(
        string $id,
        PeakKind $kind,
        string $name,
        ?int $elevationMeters,
        Position $position,
    ): self|InvalidValue {
        $name = trim($name);

        return match (true) {
            $id === '' => new InvalidValue('id', 'REQUIRED', 'The peak has no id.'),
            $name === '' => new InvalidValue('name', 'REQUIRED', 'The peak has no name.'),
            mb_strlen($name) > self::MAX_NAME_LENGTH
                => new InvalidValue('name', 'TOO_LONG', 'The name of the peak is too long.'),
            default => new self($id, $kind, $name, $elevationMeters, $position),
        };
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(
        string $id,
        PeakKind $kind,
        string $name,
        ?int $elevationMeters,
        Position $position,
    ): self {
        $peak = self::from($id, $kind, $name, $elevationMeters, $position);
        if ($peak instanceof InvalidValue) {
            throw new RuntimeException(sprintf('Stored peak "%s" is not valid: %s', $id, $peak->message));
        }

        return $peak;
    }

    /** Whether the map has one summit twice: two entries close together, one's name in the other's. */
    public function isSameSummitAs(self $other): bool
    {
        return $this->position->metersTo($other->position) <= self::SAME_SUMMIT_METERS
            && $this->sharesNameWith($other);
    }

    /** Whether the words of one name are all in the other: "Debeli" and "Debeli / Punta Grossa". */
    private function sharesNameWith(self $other): bool
    {
        $mine = self::words($this->name);
        $theirs = self::words($other->name);

        return array_diff($mine, $theirs) === [] || array_diff($theirs, $mine) === [];
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        $words = [];
        foreach (explode(' ', strtr(mb_strtolower($name), ['-' => ' ', '/' => ' ', ',' => ' '])) as $word) {
            if ($word !== '') {
                $words[] = $word;
            }
        }

        return $words;
    }
}
