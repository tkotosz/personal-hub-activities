<?php

declare(strict_types=1);

namespace App\Application\RenameActivity\Data;

final readonly class RenameCommand
{
    public function __construct(
        public string $id,
        public string $name,
        /** Null keeps the description as it is. */
        public ?string $description,
    ) {
    }
}
