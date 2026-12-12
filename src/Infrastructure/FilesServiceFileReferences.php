<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\FileReferences;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks the hub's files service for a file's id (`HEAD /files/<path>`, header `X-File-Id`, as its
 * contract says), with this service's token. Answers are remembered for the request.
 */
final class FilesServiceFileReferences implements FileReferences
{
    /** @var array<string, ?string> */
    private array $known = [];

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly LoggerInterface $logger,
        private readonly string $filesUrl,
        #[SensitiveParameter] private readonly string $token,
    ) {
    }

    public function idOf(string $path): ?string
    {
        if (array_key_exists($path, $this->known)) {
            return $this->known[$path];
        }
        $encoded = implode('/', array_map(rawurlencode(...), explode('/', $path)));
        try {
            $answer = $this->http->request('HEAD', rtrim($this->filesUrl, '/') . '/files/' . $encoded, [
                'headers' => ['Authorization' => 'Bearer ' . $this->token],
            ]);
            $id = $answer->getStatusCode() === 200 ? ($answer->getHeaders(false)['x-file-id'][0] ?? null) : null;
        } catch (ExceptionInterface $e) {
            $this->logger->warning(
                'files did not answer for {path}: {error}',
                ['path' => $path, 'error' => $e->getMessage()],
            );

            return null;
        }

        return $this->known[$path] = $id;
    }
}
