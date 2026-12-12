<?php

declare(strict_types=1);

namespace App\Application\PushTitles\Data;

final readonly class PushReport
{
    public function __construct(
        public int $pushed,
        public int $notThereYet,
        public int $failed,
    ) {
    }
}
