<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\GarminKey;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use RuntimeException;
use SensitiveParameter;

/** The Garmin key in the settings, encrypted (SecretBox, purpose `garmin-key`). */
final readonly class EncryptedGarminKey implements GarminKey
{
    private const string KEY = 'garmin.key';
    private const string EXPIRES = 'garmin.key_expires_at';

    private SecretBox $box;

    public function __construct(private Settings $settings, #[SensitiveParameter] string $appSecret)
    {
        $this->box = new SecretBox($appSecret, 'garmin-key');
    }

    public function current(): ?string
    {
        $stored = $this->settings->get(self::KEY);

        return $stored === null ? null : $this->box->open($stored);
    }

    public function set(#[SensitiveParameter] string $key, ?DateTimeImmutable $expiresAt): void
    {
        $this->settings->set(self::KEY, $this->box->seal($key));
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
