<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Domain\SiteRoutes;
use Psr\Log\LoggerInterface;
use Tkotosz\GraphQLFederation\Subgraph;

use function Safe\file_get_contents;

/**
 * The public subgraph, for anyone: schema/public.graphql. It reads only what was made for the owner's
 * site (SiteRoutes), as it was stored, and never the activities.
 */
final readonly class PublicSchema
{
    public function __construct(
        private SiteRoutes $siteRoutes,
        private LoggerInterface $logger,
        private string $schemaDir,
    ) {
    }

    public function public(): Subgraph
    {
        return new Subgraph(file_get_contents($this->schemaDir . '/public.graphql'), [
            'Query.publicRoutes' => $this->publicRoutes(...),
        ], logger: $this->logger);
    }

    /** @return ?array{lines: list<string>} */
    private function publicRoutes(): ?array
    {
        $lines = $this->siteRoutes->lines();

        return $lines === null ? null : ['lines' => $lines];
    }
}
