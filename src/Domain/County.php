<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** A county, province or state, as the map (OpenStreetMap) has it: drawn around the towns, never collected. */
final readonly class County
{
    private function __construct(
        /** The map's own id of it, e.g. `relation/123`. */
        public string $id,
        public string $name,
        /** Its border, exact to about 100 meters. */
        public Outline $shape,
    ) {
    }

    public static function from(string $id, string $name, Outline $shape): self|InvalidValue
    {
        $name = trim($name);

        return match (true) {
            $id === '' => new InvalidValue('id', 'REQUIRED', 'The county has no id.'),
            $name === '' => new InvalidValue('name', 'REQUIRED', 'The county has no name.'),
            default => new self($id, $name, $shape),
        };
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $id, string $name, Outline $shape): self
    {
        $county = self::from($id, $name, $shape);
        if ($county instanceof InvalidValue) {
            throw new RuntimeException(sprintf('Stored county "%s" is not valid: %s', $id, $county->message));
        }

        return $county;
    }
}
