<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\GarminKey;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use RuntimeException;
use SensitiveParameter;

/**
 * The Garmin key in the settings, encrypted (libsodium secretbox) with a key derived from the
 * service's APP_SECRET: the database (and its backups) alone does not give it away.
 */
final readonly class EncryptedGarminKey implements GarminKey
{
    private const string KEY = 'garmin.key';
    private const string EXPIRES = 'garmin.key_expires_at';

    private string $secretKey;

    public function __construct(private Settings $settings, #[SensitiveParameter] string $appSecret)
    {
        if ($appSecret === '') {
            throw new RuntimeException('APP_SECRET is empty: the Garmin key cannot be encrypted.');
        }
        $this->secretKey = sodium_crypto_generichash(
            'personal-hub-activities:garmin-key:' . $appSecret,
            '',
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
        );
    }

    public function current(): ?string
    {
        $stored = $this->settings->get(self::KEY);
        if ($stored === null) {
            return null;
        }
        // false means "not base64": an answer (a damaged value), reported below
        $raw = base64_decode($stored, true); // @phpstan-ignore theCodingMachineSafe.function
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('The stored Garmin key is damaged.');
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        // false means "another key": an answer, reported below
        $box = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        // @phpstan-ignore theCodingMachineSafe.function
        $key = sodium_crypto_secretbox_open($box, $nonce, $this->secretKey);
        if ($key === false) {
            throw new RuntimeException('The stored Garmin key cannot be decrypted (was APP_SECRET changed?).');
        }

        return $key;
    }

    public function set(#[SensitiveParameter] string $key, ?DateTimeImmutable $expiresAt): void
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = sodium_crypto_secretbox($key, $nonce, $this->secretKey);
        $this->settings->set(self::KEY, base64_encode($nonce . $box));
        $this->settings->set(self::EXPIRES, $expiresAt?->format(DateTimeInterface::ATOM));
    }

    public function expiresAt(): ?DateTimeImmutable
    {
        $value = $this->settings->get(self::EXPIRES);
        try {
            return $value === null ? null : new DateTimeImmutable($value);
        } catch (Exception $e) {
            throw new RuntimeException('The stored Garmin key expiry is not a time.', 0, $e);
        }
    }
}
