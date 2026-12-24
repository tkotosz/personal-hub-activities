<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** A town or village with a local government of its own, as the map (OpenStreetMap) has it. */
final readonly class Town
{
    public const int MAX_NAME_LENGTH = 200;

    private function __construct(
        /** The map's own id of it, e.g. `relation/123`. */
        public string $id,
        public string $name,
        /** Its official border, exact to about 10 meters. */
        public Outline $outline,
        /** The same border with fewer corners, to draw it. */
        public Outline $shape,
        /** Where its middle is, a point the map gives; null: the map knows none. */
        public ?Position $center,
    ) {
    }

    public static function from(
        string $id,
        string $name,
        Outline $outline,
        Outline $shape,
        ?Position $center,
    ): self|InvalidValue {
        $name = trim($name);

        return match (true) {
            $id === '' => new InvalidValue('id', 'REQUIRED', 'The town has no id.'),
            $name === '' => new InvalidValue('name', 'REQUIRED', 'The town has no name.'),
            mb_strlen($name) > self::MAX_NAME_LENGTH
                => new InvalidValue('name', 'TOO_LONG', 'The name of the town is too long.'),
            default => new self($id, $name, $outline, $shape, $center),
        };
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(
        string $id,
        string $name,
        Outline $outline,
        Outline $shape,
        ?Position $center,
    ): self {
        $town = self::from($id, $name, $outline, $shape, $center);
        if ($town instanceof InvalidValue) {
            throw new RuntimeException(sprintf('Stored town "%s" is not valid: %s', $id, $town->message));
        }

        return $town;
    }

    public function withCenter(Position $center): self
    {
        return new self($this->id, $this->name, $this->outline, $this->shape, $center);
    }
}
