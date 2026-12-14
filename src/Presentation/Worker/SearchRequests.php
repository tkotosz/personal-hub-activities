<?php

declare(strict_types=1);

namespace App\Presentation\Worker;

use App\Application\ResendSearchDocuments\Data\ReindexRequest;
use App\Application\ResendSearchDocuments\ResendSearchDocuments;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Tkotosz\CloudEventsOutbox\Messenger\CloudEventMessage;

/**
 * The worker's way in for the search service's requests: `search.reindex.requested`, taken from
 * the `search` transport (the `activities` queue, bound to that type only), runs
 * ResendSearchDocuments. Any other event arriving there is ignored.
 */
final readonly class SearchRequests
{
    public function __construct(private ResendSearchDocuments $resend, private LoggerInterface $logger)
    {
    }

    #[AsMessageHandler(fromTransport: 'search')]
    public function __invoke(CloudEventMessage $message): void
    {
        $event = $message->event;
        if ($event->getType() !== 'search.reindex.requested') {
            return;
        }
        $data = $event->getData();
        $reindexId = is_array($data) && is_string($data['reindexId'] ?? null) ? $data['reindexId'] : $event->getId();
        $services = is_array($data) && is_array($data['services'] ?? null)
            ? array_values(array_filter($data['services'], is_string(...)))
            : null;
        $sent = ($this->resend)(new ReindexRequest($reindexId, $services));
        if ($sent !== null) {
            $this->logger->info(
                'Search documents sent again for a reindex.',
                ['reindexId' => $reindexId, 'count' => $sent],
            );
        }
    }
}
