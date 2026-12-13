<?php

declare(strict_types=1);

namespace App\Application\ResendSearchDocuments\Data;

/** The search service's `search.reindex.requested`: its id, and the services asked (null: every one). */
final readonly class ReindexRequest
{
    /** @param list<string>|null $services */
    public function __construct(public string $reindexId, public ?array $services)
    {
    }
}
