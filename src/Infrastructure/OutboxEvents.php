<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\Events;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/** Events through the outbox (tkotosz/cloudevents-outbox): stored in the change's transaction. */
final readonly class OutboxEvents implements Events
{
    public function __construct(private EventRecorder $recorder)
    {
    }

    public function record(string $type, ActivityId $subject, array $data): void
    {
        $this->recorder->record($type, $subject->asString(), $data);
    }

    public function recordAbout(string $type, string $subject, array $data): void
    {
        $this->recorder->record($type, $subject, $data);
    }
}
