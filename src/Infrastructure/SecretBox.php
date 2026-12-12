<?php

declare(strict_types=1);

namespace App\Infrastructure;

use RuntimeException;
use SensitiveParameter;

/**
 * Encrypts secrets kept in the settings (libsodium secretbox) with a key derived from the
 * service's APP_SECRET and what the secret is for: the database (and its backups) alone gives
 * none of them away, and one purpose's key opens nothing else.
 */
final readonly class SecretBox
{
    private string $key;

    public function __construct(#[SensitiveParameter] string $appSecret, private string $purpose)
    {
        if ($appSecret === '') {
            throw new RuntimeException(sprintf('APP_SECRET is empty: the %s cannot be encrypted.', $purpose));
        }
        $this->key = sodium_crypto_generichash(
            'personal-hub-activities:' . $purpose . ':' . $appSecret,
            '',
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
        );
    }

    /** The secret, encrypted with a fresh nonce, as base64 text for the settings. */
    public function seal(#[SensitiveParameter] string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key));
    }

    public function open(string $sealed): string
    {
        // false means "not base64": an answer (a damaged value), reported below
        $raw = base64_decode($sealed, true); // @phpstan-ignore theCodingMachineSafe.function
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException(sprintf('The stored %s is damaged.', $this->purpose));
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        // false means "another key": an answer, reported below
        // @phpstan-ignore theCodingMachineSafe.function
        $secret = sodium_crypto_secretbox_open($box, $nonce, $this->key);
        if ($secret === false) {
            throw new RuntimeException(
                sprintf('The stored %s cannot be decrypted (was APP_SECRET changed?).', $this->purpose),
            );
        }

        return $secret;
    }
}
