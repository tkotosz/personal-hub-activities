<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use Safe\Exceptions\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

use function Safe\json_decode;

/**
 * The admin GraphQL endpoint (a federation subgraph). No login check here: the service is only
 * reachable on the internal network; gateway-admin and gateway-mcp check the token.
 */
#[AsController]
final readonly class GraphQLController
{
    public function __construct(private ActivitiesSchema $schema)
    {
    }

    #[Route('/graphql/admin', methods: ['POST'])]
    public function admin(Request $request): JsonResponse
    {
        try {
            $body = json_decode($request->getContent(), true);
        } catch (JsonException) {
            $body = null;
        }
        if (!is_array($body) || !is_string($body['query'] ?? null)) {
            return new JsonResponse(['errors' => [['message' => 'Expected a JSON body with a "query" string.']]], 400);
        }
        $variables = is_array($body['variables'] ?? null) ? $body['variables'] : [];

        return new JsonResponse($this->schema->admin()->execute(
            $body['query'],
            array_filter($variables, is_string(...), ARRAY_FILTER_USE_KEY),
            is_string($body['operationName'] ?? null) ? $body['operationName'] : null,
        ));
    }
}
