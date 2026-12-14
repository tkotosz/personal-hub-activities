<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\Events;

final class InMemoryEvents implements Events
{
    /** @var list<array{type: string, subject: string, data: array<string, scalar|null>}> */
    public array $recorded = [];

    public function record(string $type, ActivityId $subject, array $data): void
    {
        $this->recorded[] = ['type' => $type, 'subject' => $subject->asString(), 'data' => $data];
    }

    public function recordAbout(string $type, string $subject, array $data): void
    {
        $this->recorded[] = ['type' => $type, 'subject' => $subject, 'data' => $data];
    }
}
