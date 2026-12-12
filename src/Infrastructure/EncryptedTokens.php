<?php

declare(strict_types=1);

namespace App\Infrastructure;

use Safe\Exceptions\JsonException;
use SensitiveParameter;

use function Safe\json_decode;
use function Safe\json_encode;

/**
 * A title target's OAuth tokens in the settings, encrypted (SecretBox, purpose
 * `<target>-tokens`): a small map such as access token, refresh token and expiry.
 */
final readonly class EncryptedTokens
{
    private SecretBox $box;

    public function __construct(
        private Settings $settings,
        #[SensitiveParameter] string $appSecret,
        private string $target,
    ) {
        $this->box = new SecretBox($appSecret, $target . '-tokens');
    }

    /** @return ?array<string, string|int> */
    public function get(): ?array
    {
        $stored = $this->settings->get($this->target . '.tokens');
        if ($stored === null) {
            return null;
        }
        try {
            $tokens = json_decode($this->box->open($stored), true);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($tokens)) {
            return null;
        }
        $clean = [];
        foreach ($tokens as $key => $value) {
            if (is_string($key) && (is_string($value) || is_int($value))) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /** @param array<string, string|int> $tokens */
    public function set(#[SensitiveParameter] array $tokens): void
    {
        $this->settings->set($this->target . '.tokens', $this->box->seal(json_encode($tokens)));
    }

    public function forget(): void
    {
        $this->settings->set($this->target . '.tokens', null);
    }
}
