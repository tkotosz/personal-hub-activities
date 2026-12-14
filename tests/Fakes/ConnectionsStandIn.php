<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use PersonalHub\Sdk\Connections\Connections;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\parse_url;

/**
 * The SDK's client for personal-hub's connections service, answered by a stand-in: each provider's
 * credential as connections would give it (`credential()`), not granted (`missing()`), or
 * connections not answering (`down()`). How often it was asked is in `asked`.
 */
final class ConnectionsStandIn
{
    /** @var array<string, array<string, mixed>|int> the answer by provider: a credential, or a status */
    private array $answers = [];

    public int $asked = 0;

    /** @param array<string, mixed> $credential */
    public function credential(string $provider, array $credential): self
    {
        $this->answers[$provider] = $credential;

        return $this;
    }

    public function missing(string $provider): self
    {
        $this->answers[$provider] = 409;

        return $this;
    }

    public function down(string $provider): self
    {
        $this->answers[$provider] = 503;

        return $this;
    }

    public function client(): Connections
    {
        return new Connections(new MockHttpClient(function (string $method, string $url): MockResponse {
            ++$this->asked;
            $path = parse_url($url, PHP_URL_PATH);
            $provider = explode('/', is_string($path) ? $path : '')[2] ?? '';
            $answer = $this->answers[$provider] ?? 409;
            if (is_int($answer)) {
                return new MockResponse(
                    json_encode(['error' => $answer === 409 ? 'not_granted' : 'provider_unavailable']),
                    ['http_code' => $answer],
                );
            }

            return new MockResponse(json_encode($answer));
        }), 'activities.test', new FrozenClock());
    }
}
